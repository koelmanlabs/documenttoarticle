/**
 * Recognises the text in a picture of a page, with Tesseract.js. Everything happens in the browser of the user.
 *
 * The result has the same shape as what Document To Article reads from a page with real text, so that the same code
 * finds the paragraphs, headings, lists and tables in it.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 2 or later
 */

const version = new URL(import.meta.url).search;
const vendor = new URL('../vendor/tesseract', import.meta.url).href;
const { default: Tesseract } = await import(vendor + '/tesseract.esm.min.js' + version);

/** The size at which Tesseract reads best. */
const DOTS = 200;
const MAX_PIXELS = 16e6;
const TONE = 16;
/** Below this, most of what was read is not what is on the page. */
const ENOUGH = 60;

/** @param {string[]} languages Codes of three letters, such as nld. */
export async function start(languages) {
  let ready = false;
  let fail;
  // When a file cannot be loaded, Tesseract only tells it here.
  const failure = new Promise((_, reject) => { fail = reject; });
  failure.catch(() => {});
  const work = Tesseract.createWorker(languages.join('+'), Tesseract.OEM.LSTM_ONLY, {
    workerPath: vendor + '/worker.min.js',
    // Every browser that can read a PDF here has these fast instructions, so the slower versions are not needed.
    corePath: vendor + '/tesseract-core-simd-lstm.wasm.js',
    langPath: new URL('../languages', import.meta.url).href,
    workerBlobURL: false,
    cacheMethod: 'none',
    errorHandler: error => (ready ? console.warn(error) : fail(new Error(String(error)))),
  });
  const worker = await Promise.race([work, failure]);
  ready = true;
  await worker.setParameters({ tessedit_pageseg_mode: Tesseract.PSM.AUTO, user_defined_dpi: String(DOTS) });

  return { page: draw => readPage(worker, draw), stop: () => worker.terminate() };
}

/**
 * @param {{width: number, height: number, render: function(number): Promise<HTMLCanvasElement>}} source A page, in points.
 *
 * @returns {Promise<?{width: number, height: number, items: object[], rules: object[], pictures: object[]}>} Nothing if there is no text to read.
 */
async function readPage(worker, source) {
  const scale = Math.min(DOTS / 72, Math.sqrt(MAX_PIXELS / (source.width * source.height)));
  let canvas = await source.render(scale);
  canvas = turn(canvas, skew(ink(canvas, 4)));
  let found = await recognise(worker, canvas);

  // Perhaps the paper was on its side, or upside down.
  if (!isGood(found) && found.words.filter(word => word.confidence > 85 && /\p{L}{4}/u.test(word.text)).length < 12) {
    for (const angle of [Math.PI / 2, -Math.PI / 2, Math.PI]) {
      const other = turn(canvas, angle);
      const result = await recognise(worker, other);

      // The letters of a page that is on its side can look like short words.
      if (result.confidence > Math.max(75, found.confidence + 12) && isGood(result)) {
        [canvas, found] = [other, result];
        break;
      }
    }
  }

  const page = ink(canvas, 2);

  // Next to nothing on the paper: an empty page, perhaps with a number, or only a few words.
  const empty = page.dark.reduce((total, one) => total + one, 0) < page.dark.length * 0.0004;
  const few = empty && found.confidence > 75 && found.words.some(word => /\p{L}{3}/u.test(word.text));

  if (!isGood(found) && !few) {
    return empty ? { width: canvas.width / scale, height: canvas.height / scale, items: [], rules: [], pictures: [] } : null;
  }

  const rules = lines(page);
  const pictures = photos(page, found.words, rules);
  const inside = word => pictures.some(one => {
    const [x, y] = [(word.x0 + word.x1) / 2, (word.y0 + word.y1) / 2];

    return x > one.x0 && x < one.x1 && y > one.y0 && y < one.y1;
  });
  const words = found.words.filter(word => !inside(word) && (word.confidence > 25 || (word.sure && /[\p{L}\p{N}]{2}/u.test(word.text))) && !(word.confidence < 50 && !/[\p{L}\p{N}]{2}/u.test(word.text)) && !(word.confidence < 80 && /^[^\p{L}\p{N}€$£%&()-]+$/u.test(word.text)));
  const points = one => ({ x0: one.x0 / scale, y0: one.y0 / scale, x1: one.x1 / scale, y1: one.y1 / scale });
  const free = rules.filter(rule => !pictures.some(one => rule.x0 >= one.x0 - 6 && rule.x1 <= one.x1 + 6 && rule.y0 >= one.y0 - 6 && rule.y1 <= one.y1 + 6));

  return {
    width: canvas.width / scale,
    height: canvas.height / scale,
    items: words.map(word => ({
      text: word.text, x0: word.x0 / scale, x1: word.x1 / scale, y: word.baseline / scale, size: word.size / scale,
      bold: false, italic: false, href: '', role: 0, space: true, recognised: true,
    })),
    rules: free.map(points),
    pictures: await Promise.all(pictures.map(async one => ({ ...points(one), picture: await cut(canvas, one, scale) }))),
  };
}

const isGood = found => !found.standing && found.confidence >= ENOUGH && found.words.filter(word => word.confidence >= ENOUGH && /\p{L}{2}/u.test(word.text)).length > 2;

async function recognise(worker, canvas) {
  const { data } = await worker.recognize(canvas, {}, { text: false, blocks: true });
  const words = [];

  for (const line of (data.blocks || []).flatMap(block => block.paragraphs).flatMap(paragraph => paragraph.lines)) {
    const { baseline, rowAttributes } = line;
    const slope = (baseline.y1 - baseline.y0) / Math.max(1, baseline.x1 - baseline.x0);
    // The height of an x is what Tesseract measures best. It is about half of what is called the size of a font.
    const size = Math.max(1, rowAttributes.rowHeight - rowAttributes.ascenders - rowAttributes.descenders) / 0.52;

    // Specks and frames are taken for signs.
    if (!line.words.some(word => /[\p{L}\p{N}]/u.test(word.text))) {
      continue;
    }

    // An odd word, like the name of a file, is still text when the words beside it are.
    const sure = line.words.some(word => word.confidence > 85 && /\p{L}{3}/u.test(word.text));

    line.words.forEach((word, index) => {
      const { x0, y0, x1, y1 } = word.bbox;
      let text = word.text.trim();
      let { confidence } = word;

      if (!text) {
        return;
      }

      // Dots in front of a list look like all kinds of signs.
      const next = line.words[index + 1];

      if (index === 0 && next && (/^[+*=~«»¢©®°¥●]$/.test(text) || (/^[eo]$/.test(text) && next.bbox.x0 - x1 > size * 0.45))) {
        text = '•';
        confidence = 100;
      } else if (index === 0 && next && /^[-–—_]$/.test(text) && next.bbox.x0 - x1 > size * 0.45) {
        text = '–';
        confidence = 100;
      }

      words.push({ text, x0, y0, x1, y1, confidence, sure, size, first: index === 0, baseline: baseline.y0 + slope * ((x0 + x1) / 2 - baseline.x0) });
    });
  }

  numbers(words);
  dots(canvas, words);

  // Tesseract can read lines that stand upright too, but then the page is on its side.
  const long = words.filter(word => /\p{L}{4}/u.test(word.text) && word.confidence > 50);
  const standing = long.filter(word => word.y1 - word.y0 > word.x1 - word.x0).length > long.length * 0.3;

  // Signs do not count: a row of dots says nothing about how well the words were read.
  const length = word => (word.text.match(/[\p{L}\p{N}]/gu) || []).length;
  const letters = words.reduce((total, word) => total + length(word), 0);

  return { words, letters, standing, confidence: letters ? words.reduce((total, word) => total + word.confidence * length(word), 0) / letters : 0 };
}

/** The numbers of a list are short and stand apart, so they are often lost or taken for a letter. The others tell what they were. */
function numbers(words) {
  // What is left of the number is sometimes read apart from the line, with only the dot in the line itself.
  for (const dot of words.filter(word => word.first && word.text === '.')) {
    const rest = words.findIndex(one => one !== dot && one.text.length < 3 && one.x1 > dot.x0 - dot.size && one.x1 <= dot.x1 && Math.abs((one.y0 + one.y1) / 2 - dot.baseline + dot.size * 0.3) < dot.size * 0.5);

    if (rest >= 0) {
      words.splice(rest, 1);
    }
  }

  const starts = words.filter(word => word.first).sort((a, b) => a.baseline - b.baseline);

  starts.forEach((word, index) => {
    if (!/^(\.|[1lILi|]\.?)$/.test(word.text)) {
      return;
    }

    for (const step of [1, 2, -1, -2, 3]) {
      const other = starts[index + step];
      const known = other?.text.match(/^(\d{1,2})([.)])$/);
      const number = known ? Number(known[1]) - step : 0;

      if (number > 0 && (word.text === '.' || number === 1) && Math.abs(other.x0 - word.x0) < word.size * 1.2) {
        word.text = number + known[2];
        word.x0 = Math.min(word.x0, other.x0);
        word.confidence = 100;
        break;
      }
    }
  });
}

/** A small dot in front of a line is sometimes not seen at all. Look for it where the other lines of the list have theirs. */
function dots(canvas, words) {
  const context = canvas.getContext('2d', { willReadFrequently: true });

  for (const dot of words.filter(word => word.first && word.text === '•')) {
    const text = words.filter(word => word.x0 > dot.x1 && Math.abs(word.baseline - dot.baseline) < dot.size * 0.3).sort((a, b) => a.x0 - b.x0)[0];

    if (!text) {
      continue;
    }

    for (const word of words.filter(one => one.first && one !== dot && Math.abs(one.x0 - text.x0) < dot.size * 0.3 && Math.abs(one.baseline - dot.baseline) < dot.size * 12)) {
      const x = Math.max(0, Math.round(dot.x0 - dot.size * 0.25));
      const wide = Math.round(Math.min(word.x0 - dot.size * 0.2, dot.x1 + dot.size * 0.25)) - x;
      const y = Math.max(0, Math.round(word.baseline - dot.size * 0.7));
      const high = Math.round(word.baseline) - y;

      if (wide < 3 || high < 3) {
        continue;
      }

      const { data } = context.getImageData(x, y, wide, high);
      const tones = [];

      for (let i = 0; i < data.length; i += 4) {
        tones.push((data[i] + data[i + 1] + data[i + 2]) / 3);
      }

      const paper = [...tones].sort((a, b) => a - b)[tones.length >> 1];
      const dark = tones.map((tone, index) => (tone < paper - 70 ? index : -1)).filter(index => index >= 0);
      const across = dark.map(index => index % wide);
      const least = dot.size * 0.07;
      const most = dot.size * 0.45;
      const fits = range => range >= least && range <= most;

      // A number or a letter is higher than a dot.
      if (dark.length && fits(Math.max(...across) - Math.min(...across) + 1) && fits(((dark.at(-1) - dark[0]) / wide) + 1)) {
        word.first = false;
        words.push({ text: '•', x0: dot.x0, x1: dot.x1, y0: y, y1: y + high, confidence: 100, size: word.size, first: true, baseline: word.baseline });
      }
    }
  }
}

/** Which parts of the page are dark, at a lower resolution. A dot is dark when one of the dots it is made of is. */
function ink(canvas, step) {
  const { width, height } = canvas;
  const { data } = canvas.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, width, height);
  const count = new Uint32Array(256);
  const light = i => (data[i] * 77 + data[i + 1] * 151 + data[i + 2] * 28) >> 8;

  for (let i = 0; i < data.length; i += 68) {
    count[light(i)]++;
  }

  // The colour of the paper is the one that occurs most.
  let paper = 255;

  for (let i = 100; i < 256; i++) {
    paper = count[i] > count[paper] ? i : paper;
  }

  const limit = paper - Math.max(45, paper * 0.28);
  const [columns, rows] = [Math.floor(width / step), Math.floor(height / step)];
  const dark = new Uint8Array(columns * rows);
  // How light the paper is in every block of 16 dots, apart from the letters.
  const wide = Math.ceil(width / TONE);
  const [tones, counts] = [new Float64Array(wide * Math.ceil(height / TONE)), new Uint32Array(wide * Math.ceil(height / TONE))];

  for (let y = 0; y < rows * step; y++) {
    const row = Math.floor(y / step) * columns;
    const block = Math.floor(y / TONE) * wide;

    for (let x = 0; x < columns * step; x++) {
      const value = light((y * width + x) * 4);

      if (value < limit) {
        dark[row + Math.floor(x / step)] = 1;
      } else {
        tones[block + Math.floor(x / TONE)] += value;
        counts[block + Math.floor(x / TONE)]++;
      }
    }
  }

  tones.forEach((value, i) => { tones[i] = counts[i] > TONE * TONE * 0.2 ? value / counts[i] : 0; });

  return { dark, columns, rows, step, tones };
}

/** How far the page is tilted: lines of text give the sharpest pattern when they are level. */
function skew({ dark, columns, rows }) {
  const dots = [];

  for (let y = 0; y < rows; y++) {
    for (let x = 0; x < columns; x++) {
      // The lower edges of the letters say most.
      if (dark[y * columns + x] && !dark[(y + 1) * columns + x]) {
        dots.push(x - columns / 2, y);
      }
    }
  }

  if (dots.length < 400) {
    return 0;
  }

  const thin = Math.max(1, Math.floor(dots.length / 160000)) * 2;
  const sharpness = angle => {
    const slope = Math.tan(angle);
    const levels = new Float64Array(rows + columns + 2);

    for (let i = 0; i < dots.length; i += thin) {
      levels[Math.round(dots[i + 1] - dots[i] * slope + columns / 2)]++;
    }

    return levels.reduce((total, level) => total + level * level, 0);
  };
  const best = (from, to, step) => {
    let [angle, score] = [0, -1];

    for (let one = from; one <= to + 1e-9; one += step) {
      const value = sharpness(one);

      if (value > score) {
        [angle, score] = [one, value];
      }
    }

    return angle;
  };
  const degree = Math.PI / 180;
  const rough = best(-5 * degree, 5 * degree, 0.25 * degree);
  const angle = best(rough - 0.25 * degree, rough + 0.25 * degree, 0.05 * degree);

  // Without a clear winner it is better to leave the page as it is.
  return Math.abs(angle) < 0.1 * degree || sharpness(angle) < sharpness(0) * 1.03 ? 0 : -angle;
}

function turn(canvas, angle) {
  if (!angle) {
    return canvas;
  }

  const quarter = Math.abs(Math.abs(angle) - Math.PI / 2) < 0.01;
  const turned = document.createElement('canvas');
  [turned.width, turned.height] = quarter ? [canvas.height, canvas.width] : [canvas.width, canvas.height];
  const context = turned.getContext('2d', { willReadFrequently: true });
  context.fillStyle = '#fff';
  context.fillRect(0, 0, turned.width, turned.height);
  context.translate(turned.width / 2, turned.height / 2);
  context.rotate(angle);
  context.drawImage(canvas, -canvas.width / 2, -canvas.height / 2);

  return turned;
}

/** The lines around and in tables. */
function lines({ dark, columns, rows, step }) {
  const found = [];
  const search = (outer, inner, at, shortest, add) => {
    for (let a = 5; a < outer - 5; a++) {
      let [from, gap, open] = [-1, 0, 0];

      for (let b = 0; b <= inner; b++) {
        if (b < inner && dark[at(a, b)]) {
          from = from < 0 ? b : from;
          gap = 0;
          // Thin: next to it, it is light on both sides.
          open += dark[at(a - 5, b)] || dark[at(a + 5, b)] ? 0 : 1;
        } else if (from >= 0 && (++gap > 2 || b === inner)) {
          const end = b - gap + 1;

          if (end - from >= shortest && open > (end - from) * 0.7) {
            add(a * step, from * step, end * step);
          }

          [from, open] = [-1, 0];
        }
      }
    }
  };
  search(rows, columns, (y, x) => y * columns + x, 40, (y, x0, x1) => found.push({ x0, x1, y0: y, y1: y + step }));
  search(columns, rows, (x, y) => y * columns + x, 28, (x, y0, y1) => found.push({ x0: x, x1: x + step, y0, y1 }));

  return found;
}

/** Groups of cells that are next to each other. */
function join(cells, least, wide, high, room) {
  const seen = new Uint8Array(cells.length);
  const groups = [];

  for (let i = 0; i < cells.length; i++) {
    if (seen[i] || cells[i] < least) {
      continue;
    }

    const group = { x0: wide, y0: high, x1: 0, y1: 0, count: 0 };
    const todo = [i];
    seen[i] = 1;

    while (todo.length) {
      const one = todo.pop();
      const [x, y] = [one % wide, Math.floor(one / wide)];
      group.count++;
      group.x0 = Math.min(group.x0, x);
      group.x1 = Math.max(group.x1, x + 1);
      group.y0 = Math.min(group.y0, y);
      group.y1 = Math.max(group.y1, y + 1);

      for (let v = Math.max(0, y - room); v <= Math.min(high - 1, y + room); v++) {
        for (let u = Math.max(0, x - room); u <= Math.min(wide - 1, x + room); u++) {
          if (!seen[v * wide + u] && cells[v * wide + u] >= least) {
            seen[v * wide + u] = 1;
            todo.push(v * wide + u);
          }
        }
      }
    }

    groups.push(group);
  }

  return groups;
}

/** Photos and drawings: what is dark, but is no text and no line. */
function photos({ dark, columns, rows, step, tones }, words, rules) {
  const rest = Uint8Array.from(dark);
  const clear = (one, room) => {
    for (let y = Math.max(0, Math.floor(one.y0 / step) - room); y <= Math.min(rows - 1, Math.ceil(one.y1 / step) + room); y++) {
      rest.fill(0, y * columns + Math.max(0, Math.floor(one.x0 / step) - room), y * columns + Math.min(columns - 1, Math.ceil(one.x1 / step) + room) + 1);
    }
  };
  words.filter(word => word.confidence >= ENOUGH).forEach(word => clear(word, 1));
  rules.forEach(rule => clear(rule, 1));

  const cell = 8;
  const [wide, high] = [Math.ceil(columns / cell), Math.ceil(rows / cell)];
  const cells = new Uint16Array(wide * high);

  rest.forEach((value, i) => {
    if (value) {
      cells[Math.floor(Math.floor(i / columns) / cell) * wide + Math.floor((i % columns) / cell)]++;
    }
  });

  // A block of the page is as large as a cell. Where the paper has another colour there can be a drawing or a screenshot.
  const common = tones.filter(tone => tone > 0).sort()[Math.floor(tones.length / 2)] || 255;
  const tinted = Uint8Array.from(cells, (_, i) => tones[i] < common - 7 ? 1 : 0);
  const areas = join(tinted, 1, wide, high, 1).filter(one => one.x1 - one.x0 > 12 && one.y1 - one.y0 > 8 && one.count > (one.x1 - one.x0) * (one.y1 - one.y0) * 0.3);
  const groups = join(cells, 6, wide, high, 2);

  const size = cell * step;
  const inch = DOTS / size;
  const close = (a, b, room) => a.x0 <= b.x1 + room && b.x0 <= a.x1 + room && a.y0 <= b.y1 + room && b.y0 <= a.y1 + room;
  const within = (word, one) => (word.x0 + word.x1) / 2 > one.x0 * size && (word.x0 + word.x1) / 2 < one.x1 * size && (word.y0 + word.y1) / 2 > one.y0 * size && (word.y0 + word.y1) / 2 < one.y1 * size;
  // Bold or dirty letters, of which only a few were hard to read.
  const isText = one => {
    const inside = words.filter(word => word.confidence > 30 && /\p{L}{3}/u.test(word.text) && within(word, one));

    return inside.length > 1 && inside.reduce((total, word) => total + (word.x1 - word.x0) * (word.y1 - word.y0), 0) > (one.x1 - one.x0) * (one.y1 - one.y0) * size * size * 0.35;
  };
  const large = groups.filter(one => {
    const [w, h] = [one.x1 - one.x0, one.y1 - one.y0];
    // The dark edge of a copy.
    const edge = (one.x0 === 0 || one.y0 === 0 || one.x1 >= wide - 1 || one.y1 >= high - 1) && Math.min(w, h) < inch;

    return w >= inch * 0.6 && h >= inch * 0.45 && one.count > w * h * 0.2 && !edge && w * h < wide * high * 0.9 && !isText(one);
  });

  // On coloured paper there can be normal text too, such as in a table. In a picture little can be read.
  for (const one of areas) {
    const [w, h] = [one.x1 - one.x0, one.y1 - one.y0];
    const inside = words.filter(word => within(word, one));
    const length = inside.reduce((total, word) => total + word.text.length, 0);
    const read = inside.reduce((total, word) => total + word.text.length * word.confidence, 0) / Math.max(1, length);
    let [filled, shade] = [0, 0];

    for (let y = one.y0; y < one.y1; y++) {
      for (let x = one.x0; x < one.x1; x++) {
        filled += cells[y * wide + x] >= 3 ? 1 : 0;
        shade += tinted[y * wide + x] ? tones[y * wide + x] : 0;
      }
    }

    if (w >= inch && h >= inch * 0.6 && w * h < wide * high * 0.9 && (filled > w * h * 0.03 || shade / one.count < common - 25) && (length < 15 || read < 85)) {
      large.push(one);
    }
  }

  // Pieces next to it belong to it, such as the words in a drawing.
  for (let again = true; again;) {
    again = false;

    for (const one of large.filter(other => !other.used)) {
      if (one.used) {
        continue;
      }

      for (const list of [groups, large]) {
        const index = list.findIndex(other => other !== one && !other.used && close(one, other, 2));

        if (index >= 0) {
          const other = list[index];
          Object.assign(one, { x0: Math.min(one.x0, other.x0), y0: Math.min(one.y0, other.y0), x1: Math.max(one.x1, other.x1), y1: Math.max(one.y1, other.y1) });
          other.used = true;
          again = true;
        }
      }
    }
  }

  return large.filter(one => !one.used).map(one => ({
    x0: Math.max(0, one.x0 * size - 4), y0: Math.max(0, one.y0 * size - 4), x1: Math.min(columns * step, one.x1 * size + 4), y1: Math.min(rows * step, one.y1 * size + 4),
  })).filter(one => {
    const inside = words.filter(word => word.confidence > 80 && /\p{L}{2}/u.test(word.text) && word.x0 >= one.x0 && word.x1 <= one.x1 && word.y0 >= one.y0 && word.y1 <= one.y1);

    // With this many words it is text, on a dark or dirty background.
    return inside.length < 60;
  });
}

async function cut(canvas, one, scale) {
  const [width, height] = [Math.round(one.x1 - one.x0), Math.round(one.y1 - one.y0)];
  const part = document.createElement('canvas');
  [part.width, part.height] = [width, height];
  part.getContext('2d').drawImage(canvas, one.x0, one.y0, width, height, 0, 0, width, height);
  const blob = await new Promise(done => { part.toBlob(done, 'image/jpeg', 0.85); });

  return { data: new Uint8Array(await blob.arrayBuffer()), extension: 'jpg', width: Math.round(width / scale * 96 / 72), height: Math.round(height / scale * 96 / 72) };
}
