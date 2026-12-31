/**
 * Reads a PDF in the browser of the user, with PDF.js. The PDF itself never goes to the server: only the text and the
 * pictures do, in a small zip archive that the server handles as strictly as every other document.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

// With the version behind the names, a browser does not mix files of an old and a new version.
const version = new URL(import.meta.url).search;
const pdfjs = await import('../vendor/pdfjs/pdf.min.js' + version);
const { layout } = await import('./pdf-layout.js' + version);
const { zip } = await import('./zip.js' + version);

const vendor = new URL('../vendor/pdfjs/', import.meta.url).href;
const { OPS, Util } = pdfjs;
const MAX_PAGES = 1000;

pdfjs.GlobalWorkerOptions.workerSrc = vendor + 'pdf.worker.min.js' + version;

export class PdfError extends Error {}

const box = (matrix, x0, y0, x1, y1) => {
  const points = [[x0, y0], [x1, y0], [x0, y1], [x1, y1]].map(([x, y]) => [matrix[0] * x + matrix[2] * y + matrix[4], matrix[1] * x + matrix[3] * y + matrix[5]]);
  const [xs, ys] = [points.map(point => point[0]), points.map(point => point[1])];

  return { x0: Math.min(...xs), y0: Math.min(...ys), x1: Math.max(...xs), y1: Math.max(...ys) };
};
const meet = (a, b) => ({ x0: Math.max(a.x0, b.x0), y0: Math.max(a.y0, b.y0), x1: Math.min(a.x1, b.x1), y1: Math.min(a.y1, b.y1) });
const join = (a, b) => ({ x0: Math.min(a.x0, b.x0), y0: Math.min(a.y0, b.y0), x1: Math.max(a.x1, b.x1), y1: Math.max(a.y1, b.y1) });
const touch = (a, b, room = 0) => a.x0 <= b.x1 + room && b.x0 <= a.x1 + room && a.y0 <= b.y1 + room && b.y0 <= a.y1 + room;
const area = one => Math.max(0, one.x1 - one.x0) * Math.max(0, one.y1 - one.y0);

/** Joins boxes that touch each other, because one picture is often stored in pieces. */
function cluster(boxes, room) {
  const groups = [];

  for (const one of boxes) {
    let group = { ...one, count: 1, curved: one.curved ? 1 : 0 };

    for (let i = groups.length - 1; i >= 0; i--) {
      if (touch(groups[i], group, room)) {
        const other = groups.splice(i, 1)[0];
        group = { ...join(other, group), count: other.count + group.count, curved: other.curved + group.curved, scale: Math.max(other.scale || 0, group.scale || 0), alt: other.alt || group.alt };
        i = groups.length;
      }
    }

    groups.push(group);
  }

  return groups;
}

/** Follows the drawing commands of a page, to learn where the lines and the pictures are. */
function drawings(list, page, viewport, alts) {
  const whole = { x0: 0, y0: 0, x1: viewport.width, y1: viewport.height };
  const [rules, pictures, shapes] = [[], [], []];
  const stack = [];
  const marks = [];
  let state = { matrix: viewport.transform, clip: whole };
  let clipping = false;
  const push = () => stack.push({ ...state });
  const pop = () => { state = stack.pop() || state; };
  const picture = (matrix, scale) => {
    const place = box(matrix, 0, 0, 1, 1);
    const seen = meet(place, state.clip);

    if (area(seen) > 4) {
      pictures.push({ ...seen, scale, alt: marks.findLast(mark => alts.has(mark)) ? alts.get(marks.findLast(mark => alts.has(mark))) : '' });
    }
  };
  const density = (width, matrix) => width / Math.max(1, Math.hypot(matrix[0], matrix[1]));

  list.fnArray.forEach((operation, index) => {
    const args = list.argsArray[index];

    switch (operation) {
      case OPS.save:
        push();
        break;
      case OPS.restore:
        pop();
        break;
      case OPS.transform:
        state.matrix = Util.transform(state.matrix, args);
        break;
      case OPS.paintFormXObjectBegin:
        push();
        state.matrix = args[0] ? Util.transform(state.matrix, args[0]) : state.matrix;
        state.clip = args[1] ? meet(state.clip, box(state.matrix, ...args[1])) : state.clip;
        break;
      case OPS.beginGroup:
        push();
        break;
      case OPS.paintFormXObjectEnd:
      case OPS.endGroup:
        pop();
        break;
      case OPS.beginMarkedContent:
        marks.push('');
        break;
      case OPS.beginMarkedContentProps:
        marks.push(args[1] === null || args[1] === undefined ? '' : String(args[1]));
        break;
      case OPS.endMarkedContent:
        marks.pop();
        break;
      case OPS.clip:
      case OPS.eoClip:
        clipping = true;
        break;
      case OPS.paintImageXObject:
        picture(state.matrix, density(args[1], state.matrix));
        break;
      case OPS.paintInlineImageXObject:
        picture(state.matrix, density(args[0]?.width || 100, state.matrix));
        break;
      case OPS.paintImageMaskXObject:
        picture(state.matrix, density(args[0]?.width || 100, state.matrix));
        break;
      case OPS.paintImageXObjectRepeat:
        for (let i = 0; i < args[3].length; i += 2) {
          picture(Util.transform(state.matrix, [args[1], 0, 0, args[2], args[3][i], args[3][i + 1]]), 2);
        }
        break;
      case OPS.paintInlineImageXObjectGroup:
        (args[1] || []).forEach(one => picture(Util.transform(state.matrix, one.transform), 2));
        break;
      case OPS.paintImageMaskXObjectGroup:
        (args[0] || []).forEach(one => picture(Util.transform(state.matrix, one.transform), 2));
        break;
      case OPS.shadingFill:
        shapes.push({ ...state.clip, curved: false });
        break;
      case OPS.constructPath: {
        const [paint, [data], limits] = args;

        if (!data || !limits) {
          clipping = false;
          break;
        }

        const place = box(state.matrix, limits[0], limits[1], limits[2], limits[3]);

        if (clipping) {
          state.clip = meet(state.clip, place);
          clipping = false;
        }

        if (paint !== OPS.endPath && area(meet({ x0: place.x0 - 1, x1: place.x1 + 1, y0: place.y0 - 1, y1: place.y1 + 1 }, state.clip)) > 0) {
          path(data, state.matrix, [OPS.fill, OPS.eoFill].includes(paint), place);
        }
        break;
      }
      default:
    }
  });

  return { rules, pictures, shapes };

  function path(data, matrix, filled, place) {
    const parts = [];
    let part = null;
    let curved = false;
    const at = i => [matrix[0] * data[i] + matrix[2] * data[i + 1] + matrix[4], matrix[1] * data[i] + matrix[3] * data[i + 1] + matrix[5]];

    for (let i = 0; i < data.length;) {
      switch (data[i++]) {
        case 0:
          part = [at(i)];
          parts.push(part);
          i += 2;
          break;
        case 1:
          part?.push(at(i));
          i += 2;
          break;
        case 2:
          curved = true;
          part?.push(at(i + 4));
          i += 6;
          break;
        case 3:
          curved = true;
          part?.push(at(i + 2));
          i += 4;
          break;
        default:
          part?.push(part[0]);
      }
    }

    for (const points of parts) {
      const [xs, ys] = [points.map(point => point[0]), points.map(point => point[1])];
      const one = { x0: Math.min(...xs), y0: Math.min(...ys), x1: Math.max(...xs), y1: Math.max(...ys) };
      const slanted = points.some((point, i) => i && Math.abs(point[0] - points[i - 1][0]) > 1 && Math.abs(point[1] - points[i - 1][1]) > 1);

      if (curved || slanted) {
        shapes.push({ ...place, curved: true });

        return;
      }

      // A thin box is a line too; Word draws the borders of tables like that.
      if (one.x1 - one.x0 < 3 || one.y1 - one.y0 < 3) {
        rules.push(one);
      } else if (!filled) {
        points.forEach((point, i) => {
          if (i) {
            const last = points[i - 1];
            rules.push({ x0: Math.min(point[0], last[0]), x1: Math.max(point[0], last[0]), y0: Math.min(point[1], last[1]), y1: Math.max(point[1], last[1]) });
          }
        });
      }

      shapes.push({ ...one, curved: false });
    }
  }
}

/** The headings, the decoration and the descriptions of pictures, in a PDF that tells them. */
function structure(tree) {
  const [roles, alts] = [new Map(), new Map()];
  const walk = (node, role, alt) => {
    if (node.type === 'content') {
      if (role) {
        roles.set(node.id, role);
      }

      if (alt) {
        alts.set(node.id, alt);
      }
    }

    const heading = /^H([1-6])?$/.exec(node.role || '');
    const next = heading ? Number(heading[1] || 1) : node.role === 'Title' ? 1 : role;
    (node.children || []).forEach(child => walk(child, next, node.alt || alt));
  };

  if (tree) {
    walk(tree, 0, '');
  }

  return { roles, alts };
}

function items(content, viewport, fonts, links, roles) {
  const found = [];
  const marks = [];
  let lost = 0;
  let space = false;

  for (const item of content.items) {
    if (item.type) {
      if (item.type === 'endMarkedContent') {
        marks.pop();
      } else {
        marks.push({ artifact: item.tag === 'Artifact', id: item.id });
      }

      continue;
    }

    const text = item.str.replace(/[\u0000-\u001F\u200B\uFEFF]/g, '');
    lost += (item.str.match(/[\u0000-\u0008\u000E-\u001F]/g) || []).length;

    if (!text.trim()) {
      space = space || text !== '' || item.hasEOL;
      continue;
    }

    const matrix = Util.transform(viewport.transform, item.transform);
    const size = Math.hypot(matrix[2], matrix[3]);
    const angle = Math.atan2(matrix[1], matrix[0]);
    const font = fonts(item.fontName);
    const twin = found.at(-1);

    // Some programs make letters bold by drawing them twice.
    if (twin && twin.text === text && Math.abs(twin.x - matrix[4]) < size * 0.12 && Math.abs(twin.y - matrix[5]) < size * 0.12) {
      twin.bold = true;
      continue;
    }

    const mark = marks.findLast(one => one.id);

    if (size < 1 || marks.some(one => one.artifact)) {
      continue;
    }

    found.push({
      text, size, angle, x: matrix[4], y: matrix[5], width: item.width, rtl: item.dir === 'rtl', bold: font.bold, italic: font.italic,
      role: mark ? roles.get(mark.id) || 0 : 0, space: space || /^\s/.test(text),
    });
    space = /\s$/.test(text);
  }

  straighten(found);

  // A table can lie on its side on a page that stands upright: read in the direction that most of the text has.
  const turns = new Map();
  found.forEach(item => {
    const quarter = Math.round(item.angle / (Math.PI / 2));
    item.quarter = Math.abs(item.angle - quarter * Math.PI / 2) < 0.02 ? (quarter + 4) % 4 : -1;
    turns.set(item.quarter, (turns.get(item.quarter) || 0) + item.text.length);
  });
  const main = [...turns].filter(([quarter]) => quarter >= 0).sort((a, b) => b[1] - a[1])[0]?.[0] ?? 0;
  const turn = {
    0: (x, y) => [x, y], 1: (x, y) => [y, viewport.width - x], 2: (x, y) => [viewport.width - x, viewport.height - y], 3: (x, y) => [viewport.height - y, x],
  }[main];
  const turned = one => {
    const [a, b] = [turn(one.x0, one.y0), turn(one.x1, one.y1)];

    return { ...one, x0: Math.min(a[0], b[0]), x1: Math.max(a[0], b[0]), y0: Math.min(a[1], b[1]), y1: Math.max(a[1], b[1]) };
  };
  const places = links.map(turned);
  const result = [];

  for (const item of found) {
    // Text in another direction is mostly a watermark or a mark in the margin.
    if (item.quarter !== main) {
      continue;
    }

    const [x, y] = turn(item.x, item.y);
    const base = { ...item, x0: x, x1: x + item.width, y };
    const text = item.text;
    const link = places.filter(one => one.y0 < y && one.y1 > y - item.size * 0.6 && one.x0 < base.x1 - 1 && one.x1 > base.x0 + 1);

    if (!link.length || item.width <= 0) {
      result.push({ ...base, text: text.trim(), href: '' });
      continue;
    }

    // A link can cover some of the words.
    let before = 0;

    for (const word of text.match(/\s*\S+/g)) {
      const start = base.x0 + item.width * (before + word.length - word.trimStart().length) / text.length;
      const end = base.x0 + item.width * (before + word.length) / text.length;
      const href = link.find(one => (start + end) / 2 > one.x0 && (start + end) / 2 < one.x1)?.url || '';
      const last = result.at(-1);

      if (before && last.href === href) {
        last.text += word;
        last.x1 = end;
      } else {
        result.push({ ...base, text: word.trim(), href, x0: start, x1: end, space: before ? /^\s/.test(word) : base.space });
      }

      before += word.length;
    }
  }

  return { items: result, main, turned, lost };
}

/** Puts text that is a little crooked straight, such as on a page that lay crooked in the scanner. */
function straighten(found) {
  const groups = new Map();

  for (const item of found) {
    const off = item.angle - Math.round(item.angle / (Math.PI / 2)) * Math.PI / 2;

    if (Math.abs(off) >= 0.004 && Math.abs(off) < 0.3) {
      const key = Math.round(item.angle * 100);
      groups.set(key, [...(groups.get(key) || []), item]);
    }
  }

  for (const items of groups.values()) {
    // A few words are mostly a watermark or a stamp.
    if (items.length < 3 || items.reduce((total, item) => total + item.text.length, 0) < 80) {
      continue;
    }

    const angle = items.reduce((total, item) => total + item.angle, 0) / items.length;
    const right = Math.round(angle / (Math.PI / 2)) * Math.PI / 2;
    const [sin, cos] = [Math.sin(right - angle), Math.cos(right - angle)];
    const middle = ['x', 'y'].map(axis => items.reduce((total, item) => total + item[axis], 0) / items.length);

    for (const item of items) {
      const [x, y] = [item.x - middle[0], item.y - middle[1]];
      item.x = middle[0] + x * cos - y * sin;
      item.y = middle[1] + x * sin + y * cos;
      item.angle = right;
    }
  }
}

/** Draws a part of the page. Words that are also in the article are left out of the picture. */
async function cut(page, region, list, withText, maximum) {
  const wide = (region.x1 - region.x0);
  const scale = Math.min(Math.max(1, Math.min(region.scale || 2, 4)), maximum / wide, 4000 / (region.y1 - region.y0));
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(wide * scale));
  canvas.height = Math.max(1, Math.round((region.y1 - region.y0) * scale));
  const shown = page.getViewport({ scale, offsetX: -region.x0 * scale, offsetY: -region.y0 * scale });
  const texts = new Set([OPS.showText, OPS.showSpacedText, OPS.nextLineShowText, OPS.nextLineSetSpacingShowText]);
  await page.render({
    canvas, viewport: shown, annotationMode: pdfjs.AnnotationMode.DISABLE,
    operationsFilter: withText ? null : index => !texts.has(list.fnArray[index]),
  }).promise;

  const blob = type => new Promise(done => { canvas.toBlob(done, type, 0.85); });
  const [png, jpg] = [await blob('image/png'), await blob('image/jpeg')];
  const smallest = png.size < jpg.size * 1.5 ? png : jpg;
  const size = [Math.round(wide * 96 / 72), Math.round((region.y1 - region.y0) * 96 / 72)];
  canvas.width = 0;

  return { data: new Uint8Array(await smallest.arrayBuffer()), extension: smallest === png ? 'png' : 'jpg', width: size[0], height: size[1] };
}

async function readPage(page, options) {
  const viewport = page.getViewport({ scale: 1 });
  const [list, content, annotations, tree] = [
    await page.getOperatorList({ annotationMode: pdfjs.AnnotationMode.DISABLE }),
    await page.getTextContent({ includeMarkedContent: true }),
    await page.getAnnotations(),
    await page.getStructTree().catch(() => null),
  ];
  const { roles, alts } = structure(tree);
  const known = new Map();
  const fonts = name => {
    if (!known.has(name)) {
      const font = page.commonObjs.has(name) ? page.commonObjs.get(name) : {};
      const called = font.name || '';
      known.set(name, { bold: Boolean(font.bold || font.black) || /bold|black|heavy|demi|medi(?!um)|-bd|cmbx/i.test(called), italic: Boolean(font.italic) || /ital|obli|slant|-it\b|cmti|cmsl/i.test(called) });
    }

    return known.get(name);
  };
  const links = annotations.filter(one => one.subtype === 'Link' && one.url).map(one => ({ ...box(viewport.transform, ...one.rect), url: one.url }));
  const text = items(content, viewport, fonts, links, roles);

  // What somebody filled in a form is not in the text of the page.
  for (const field of annotations.filter(one => one.subtype === 'Widget' && !one.checkBox && !one.radioButton && !one.password && typeof one.fieldValue === 'string' && one.fieldValue.trim())) {
    const place = text.turned(box(viewport.transform, ...field.rect));
    text.items.push({ text: field.fieldValue.trim().replace(/\s+/g, ' '), x0: place.x0, x1: place.x1, y: place.y1 - (place.y1 - place.y0) * 0.25, size: Math.min(place.y1 - place.y0, 10), bold: false, italic: false, href: '', role: 0, space: true });
  }

  const drawn = drawings(list, page, viewport, alts);
  const full = viewport.width * viewport.height;
  const letters = text.items.reduce((total, item) => total + item.text.length, 0);
  // Some files do not tell which letters they show. What is left then is mostly signs that make no words.
  const strange = text.lost + text.items.reduce((total, item) => total + (item.text.match(/[\uE000-\uEFFF\uF100-\uF8FF\uFFFD\u0080-\u009F]/g) || []).length, 0);
  const signs = text.items.reduce((total, item) => total + (item.text.match(/[^\p{L}\p{N}\p{M}\s.…_-]/gu) || []).length, 0);
  const pictures = cluster(drawn.pictures.map(one => ({ ...one })), 1.5);
  const covering = pictures.some(one => area(one) > full * 0.5) || drawn.pictures.reduce((total, one) => total + area(one), 0) > full * 0.6;
  const result = { width: viewport.width, height: viewport.height, items: text.items, rules: drawn.rules.map(text.turned), objects: [], scanned: false, number: page.pageNumber };

  if (text.main % 2) {
    [result.width, result.height] = [viewport.height, viewport.width];
  }

  // A scan is a picture of a page. Sometimes a stamp or a page number is the only real text on it.
  if ((letters < 25 && covering) || (letters > 0 && strange > letters * 0.3) || (letters > 100 && signs > letters * 0.45)) {
    result.scanned = true;
    result.items = [];
    result.rules = [];
    result.objects = [{ x0: 0, y0: 0, x1: result.width, y1: result.height, image: { page, region: { x0: 0, y0: 0, x1: viewport.width, y1: viewport.height, scale: 2 }, list, withText: true }, alt: options.pageName(page.pageNumber) }];

    return result;
  }

  const objects = [];

  for (const picture of pictures) {
    // Pictures behind the whole page are decoration, or the scan under text that somebody already recognised.
    if (area(picture) > full * 0.8 && letters > 25) {
      continue;
    }

    if (picture.x1 - picture.x0 < 6 || picture.y1 - picture.y0 < 6) {
      continue;
    }

    objects.push({ ...picture, withText: false });
  }

  // Charts and drawings are made of lines. Tables and underlines are too, but those have no curves or slanted lines.
  for (const drawing of cluster(drawn.shapes.filter(one => area(meet(one, { x0: 0, y0: 0, x1: viewport.width, y1: viewport.height })) < full * 0.7), 4)) {
    const seen = meet(drawing, { x0: 0, y0: 0, x1: viewport.width, y1: viewport.height });
    const inside = text.items.filter(item => {
      const place = text.turned({ x0: seen.x0, y0: seen.y0, x1: seen.x1, y1: seen.y1 });

      return (item.x0 + item.x1) / 2 > place.x0 && (item.x0 + item.x1) / 2 < place.x1 && item.y > place.y0 && item.y - item.size / 2 < place.y1;
    });
    const inWords = inside.reduce((total, item) => total + item.text.split(/\s+/).length, 0);

    if (drawing.curved < 2 || seen.x1 - seen.x0 < 40 || seen.y1 - seen.y0 < 30 || area(seen) > full * 0.7 || inWords > 60 || inside.some(item => item.text.split(/\s+/).length > 12)) {
      continue;
    }

    const over = objects.filter(one => touch(one, seen));
    let region = { ...seen, alt: '', scale: 2, withText: true };

    for (const one of over) {
      region = { ...region, ...join(region, one), alt: region.alt || one.alt, scale: Math.max(region.scale, one.scale) };
      objects.splice(objects.indexOf(one), 1);
    }

    // The words belong to the drawing.
    region.x0 = Math.max(0, region.x0 - 2);
    region.y0 = Math.max(0, region.y0 - 2);
    region.x1 = Math.min(viewport.width, region.x1 + 2);
    region.y1 = Math.min(viewport.height, region.y1 + 2);
    result.items = result.items.filter(item => !inside.includes(item));
    objects.push(region);
  }

  const boxes = objects.map(one => ({ one, place: text.turned({ x0: one.x0, y0: one.y0, x1: one.x1, y1: one.y1 }) }));
  result.objects = boxes.map(({ one, place }) => ({ x0: place.x0, y0: place.y0, x1: place.x1, y1: place.y1, alt: one.alt, image: { page, region: one, list, withText: one.withText } }));
  // Lines in a drawing make no table.
  result.rules = result.rules.filter(rule => !boxes.some(({ place }) => touch(place, rule) && rule.x0 >= place.x0 - 2 && rule.x1 <= place.x1 + 2 && rule.y0 >= place.y0 - 2 && rule.y1 <= place.y1 + 2));

  return result;
}

/**
 * @param {ArrayBuffer} data The PDF.
 * @param {{width: number, progress: function(number, number, boolean): void, pageName: function(number): string, recogniser: ?function(): Promise<object>}} options
 *   The recogniser reads the text in pictures of pages. It is a separate extension, so mostly there is none.
 *
 * @returns {Promise<{file: Uint8Array, scanned: number[], recognised: number[], pages: number, blocks: object[]}>}
 */
export async function read(data, options) {
  const task = pdfjs.getDocument({
    data: new Uint8Array(data), cMapUrl: vendor + 'cmaps/', cMapPacked: true, wasmUrl: vendor + 'wasm/', enableXfa: false, fontExtraProperties: true, stopAtErrors: false, verbosity: 0,
  });
  let pdf;
  let recogniser = null;

  try {
    pdf = await task.promise;
  } catch (error) {
    await task.destroy();
    throw new PdfError(error?.name === 'PasswordException' ? 'PASSWORD' : error?.name === 'InvalidPDFException' ? 'DAMAGED' : 'FAILED', { cause: error });
  }

  try {
    if (pdf.numPages > MAX_PAGES) {
      throw new PdfError('TOO_LONG');
    }

    const pages = [];
    const broken = [];

    for (let number = 1; number <= pdf.numPages; number++) {
      options.progress(number, pdf.numPages);

      try {
        let page = await inTime(pdf.getPage(number).then(one => readPage(one, options)));

        if (page.scanned && recogniser !== false && options.recogniser) {
          options.progress(number, pdf.numPages, true);

          try {
            recogniser ??= await options.recogniser();
            page = await recognise(page, recogniser);
          } catch (error) {
            // The page can still be a picture. When it cannot even start, the next page has no use for it either.
            console.warn('Page ' + number, error);
            recogniser ??= false;
          }
        }

        pages.push(page);
      } catch (error) {
        if (error instanceof PdfError) {
          throw error;
        }

        // One damaged page is no reason to lose the others.
        console.warn('Page ' + number, error);
        broken.push(number);
      }
    }

    if (!pages.length) {
      throw new PdfError('DAMAGED');
    }

    const scanned = pages.flatMap(page => page.scanned ? [page.number] : []);

    const empty = page => !page.items.length && !page.objects.length;

    // An empty page between scans does not make it readable.
    if (pages.some(page => page.scanned || page.recognised) && pages.every(page => page.scanned || (page.recognised ? empty(page) : !page.items.length))) {
      // It is not the fault of the scan when the recognition could not start.
      throw new PdfError(recogniser === false ? 'FAILED' : 'SCANNED');
    }

    const recognised = pages.flatMap(page => page.recognised ? [page.number] : []);
    evenSizes(pages);
    const blocks = layout(pages);
    const files = [];
    const seen = new Map();
    const store = async image => {
      const { page, region, list, withText } = image.image;
      const picture = image.image.picture || await inTime(cut(page, region, list, withText, options.width || 1600));
      const key = picture.width + 'x' + picture.height + ':' + String(await digest(picture.data));

      if (!seen.has(key)) {
        seen.set(key, 'images/' + (files.length + 1) + '.' + picture.extension);
        files.push({ name: seen.get(key), data: picture.data });
      }

      return { image: seen.get(key), alt: image.alt || '', width: picture.width, height: picture.height };
    };
    const runs = async some => {
      const result = [];

      for (const run of some) {
        result.push(run.image ? await store(run.image) : run.note ? { note: await runs(run.note) } : run);
      }

      return result;
    };
    const simple = [];

    for (const block of blocks) {
      switch (block.type) {
        case 'table': {
          const rows = [];

          for (const row of block.rows) {
            const cells = [];

            for (const cell of row) {
              cells.push({ runs: await runs(cell.runs), w: cell.w, h: cell.h });
            }

            rows.push(cells);
          }

          simple.push({ type: 'table', rows });
          break;
        }

        case 'image':
          simple.push({ type: 'paragraph', align: '', runs: [await store(block.image)] });
          break;

        default:
          simple.push({
            type: block.type === 'images' ? 'paragraph' : block.type, runs: await runs(block.runs), align: block.align || '',
            level: block.level || 0, ordered: Boolean(block.ordered), number: block.number || 0,
          });
      }
    }

    const content = new TextEncoder().encode(JSON.stringify({ blocks: simple, scanned, broken, recognised }));

    return {
      file: zip([{ name: 'mimetype', data: new TextEncoder().encode('application/x-document-to-article') }, { name: 'content.json', data: content }, ...files]),
      scanned, broken, recognised, pages: pdf.numPages, blocks: simple,
    };
  } finally {
    await (recogniser || null)?.stop();
    await task.destroy();
  }
}

/** Reads the text in the picture of a page. The page stays a picture if there is nothing to read in it. */
async function recognise(scan, recogniser) {
  const { page } = scan.objects[0].image;
  const viewport = page.getViewport({ scale: 1 });
  const found = await inTime(recogniser.page({
    width: viewport.width,
    height: viewport.height,
    render: async scale => {
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(viewport.width * scale);
      canvas.height = Math.round(viewport.height * scale);
      await page.render({ canvas, viewport: page.getViewport({ scale }), annotationMode: pdfjs.AnnotationMode.DISABLE }).promise;

      return canvas;
    },
  }), 300000);

  return found ? {
    ...scan, scanned: false, recognised: true, width: found.width, height: found.height, items: found.items, rules: found.rules,
    objects: found.pictures.map(({ picture, ...place }) => ({ ...place, alt: '', image: { picture } })),
  } : scan;
}

/** The size of recognised letters is measured and differs a bit from line to line. Makes them the same. */
function evenSizes(pages) {
  const items = pages.flatMap(page => page.items);
  const read = items.filter(item => item.recognised).sort((a, b) => a.size - b.size);

  if (!read.length) {
    return;
  }

  const middle = some => {
    let letters = some.reduce((total, item) => total + item.text.length, 0) / 2;

    return some.find(item => (letters -= item.text.length) <= 0).size;
  };
  const measured = middle(read);
  const real = items.filter(item => !item.recognised).sort((a, b) => a.size - b.size);
  const known = real.length ? middle(real) : 0;
  const body = Math.abs(known / measured - 1) < 0.2 ? known : Math.round(measured * 2) / 2;
  let group = [];
  const close = () => {
    const size = group.length ? Math.round(middle(group) * 2) / 2 : 0;
    group.forEach(item => { item.size = size; });
    group = [];
  };

  for (const item of read) {
    if (item.size > measured * 0.84 && item.size < measured * 1.13) {
      item.size = body;
      continue;
    }

    if (group.length && item.size > group[0].size * 1.12) {
      close();
    }

    group.push(item);
  }

  close();
}

/** Some files are made to keep a reader busy for ever. */
function inTime(work, limit = 60000) {
  let timer;

  return Promise.race([work, new Promise((_, fail) => { timer = setTimeout(() => fail(new PdfError('FAILED')), limit); })]).finally(() => clearTimeout(timer));
}

/** To find pictures that occur more than once. The secure functions of browsers do not work on a site without https. */
function digest(data) {
  let [a, b] = [0x811c9dc5, 5381];

  for (const byte of data) {
    a = Math.imul(a ^ byte, 0x01000193);
    b = (Math.imul(b, 33) + byte) | 0;
  }

  return data.length + ':' + (a >>> 0) + ':' + (b >>> 0);
}
