/**
 * Finds paragraphs, headings, lists and tables in the loose pieces of text of a PDF.
 *
 * A PDF only says which letters are where on the page. Everything else here is derived from positions and sizes, all
 * in points, with the origin in the top left corner of the page.
 *
 * A page is { width, height, items, rules, objects }:
 *   item    { text, x0, x1, y (the baseline), size, bold, italic, href, role, space (a space came before it) }
 *   rule    { x0, y0, x1, y1 } a horizontal or vertical line
 *   object  { x0, y0, x1, y1, image, alt } a picture
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

const BULLET = /^([•◦▪▫‣⁃●○■□◆◇►▶➢➤✓✔·∙\uF000-\uF0FF]|[-–—*o§](?=\s|$))\s*/u;
const NUMBER = /^\(?(\d{1,3})[.)](?=\s|$)\s*/;
const LETTER = /^\(?([a-z]|[ivx]{2,5})[.)](?=\s|$)\s*/;
const ROMAN = ['i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x', 'xi', 'xii', 'xiii', 'xiv', 'xv', 'xvi', 'xvii', 'xviii', 'xix', 'xx'];
const LEADERS = /(\.{4,}|…{2,}|(\. ){4,}|_{4,})\s*\d*\s*$/;
const PAGE_NUMBER = /^\W*((page|pagina|seite|p\.?)\s*)?\d{1,4}(\s*(of|van|von|\/|\|)\s*\d{1,4})?\W*$/i;

const by = key => (a, b) => a[key] - b[key];
const sum = (all, value) => all.reduce((total, one) => total + value(one), 0);
const median = values => values.length ? [...values].sort((a, b) => a - b)[values.length >> 1] : 0;
const top = piece => piece.image ? piece.y0 : piece.y - piece.size * 0.75;
const bottom = piece => piece.image ? piece.y1 : piece.y + piece.size * 0.22;
const lineText = line => line.pieces.map(piece => (piece.gap ? ' ' : '') + (piece.text ?? '')).join('').trim();

/** The value that most characters have. */
function common(items, value) {
  const count = new Map();
  items.forEach(item => count.set(value(item), (count.get(value(item)) || 0) + item.text.length));

  return [...count].sort((a, b) => b[1] - a[1])[0]?.[0];
}

/** Puts pieces that stand next to each other in lines. */
function makeLines(pieces) {
  const lines = [];

  for (const piece of [...pieces].sort((a, b) => (a.image ? a.y1 : a.y) - (b.image ? b.y1 : b.y) || a.x0 - b.x0)) {
    const [y0, y1] = [top(piece), bottom(piece)];
    const line = lines.slice(-6).reverse().find(other => {
      const overlap = Math.min(y1, other.y1) - Math.max(y0, other.y0);
      // What stands on top of each other cannot be in one line.
      const covered = other.pieces.some(one => Math.min(one.x1, piece.x1) - Math.max(one.x0, piece.x0) > Math.min(one.x1 - one.x0, piece.x1 - piece.x0) * 0.6);

      return overlap > Math.min(y1 - y0, other.y1 - other.y0) * 0.5 && !covered;
    });

    if (line) {
      line.pieces.push(piece);
      line.y0 = Math.min(line.y0, y0);
      line.y1 = Math.max(line.y1, y1);
    } else {
      lines.push({ pieces: [piece], y0, y1 });
    }
  }

  for (const line of lines) {
    const texts = line.pieces.filter(piece => !piece.image);
    const rtl = sum(texts, piece => piece.rtl ? piece.text.length : -piece.text.length) > 0;
    line.pieces.sort((a, b) => rtl ? b.x1 - a.x1 : a.x0 - b.x0);
    line.size = texts.length ? common(texts, piece => piece.size) : 0;
    line.y = texts.length ? common(texts.filter(piece => piece.size === line.size), piece => piece.y) : line.y1;
    line.x0 = Math.min(...line.pieces.map(piece => piece.x0));
    line.x1 = Math.max(...line.pieces.map(piece => piece.x1));
    line.pieces.forEach((piece, index) => {
      const before = line.pieces[index - 1];
      piece.distance = before ? (rtl ? before.x0 - piece.x1 : piece.x0 - before.x1) : 0;
      piece.gap = Boolean(before) && (piece.space || piece.distance > line.size * 0.17);

      piece.raised = '';

      if (!piece.image && piece.size < line.size * 0.85 && piece.text.length < 16) {
        piece.raised = piece.y < line.y - line.size * 0.15 ? 'sup' : piece.y > line.y + line.size * 0.08 ? 'sub' : '';
      }
    });
    line.text = lineText(line);
  }

  return lines.sort(by('y'));
}

/** Splits a line where there is a wide gap. */
function segments(line) {
  const parts = [];
  line.pieces.forEach((piece, index) => {
    if (!index || piece.distance > Math.max(line.size * 1.4, 9)) {
      parts.push({ pieces: [], x0: Infinity, x1: -Infinity, y0: line.y0, y1: line.y1, y: line.y, size: line.size });
    }

    const part = parts.at(-1);
    part.pieces.push(piece);
    part.x0 = Math.min(part.x0, piece.x0);
    part.x1 = Math.max(part.x1, piece.x1);
  });
  parts.forEach(part => { part.text = lineText(part); });

  return parts;
}

/**
 * Puts the pieces of a page in the order in which people read them: columns one after the other, but text and pictures
 * over the full width in between. Gives groups of pieces that belong together.
 */
function readingOrder(pieces, depth = 0) {
  if (pieces.length < 6 || depth > 4) {
    return [pieces];
  }

  // Glue words that are close, so that what is left between them can be the space between columns.
  const parts = [];

  for (const line of makeLines(pieces)) {
    let part = null;

    for (const piece of [...line.pieces].sort(by('x0'))) {
      if (!part || piece.x0 - part.x1 > Math.max(line.size * 0.75, 6)) {
        part = { pieces: [], x0: piece.x0, x1: piece.x1, y0: line.y0, y1: line.y1, size: line.size };
        parts.push(part);
      }

      part.pieces.push(piece);
      part.x1 = Math.max(part.x1, piece.x1);
      part.words = sum(part.pieces, one => one.text ? one.text.trim().split(/\s+/).length : 0);
    }
  }

  const left = Math.min(...parts.map(part => part.x0));
  const starts = parts.map(part => part.x0).filter(x => x > left + 60).sort((a, b) => a - b);
  let best = null;

  for (let i = 0; i < starts.length; i++) {
    const x = starts[i];

    if (i && x - starts[i - 1] < 1) {
      continue;
    }

    if (starts.filter(other => Math.abs(other - x) < 3).length < 3) {
      continue;
    }

    const cut = x - 2;
    const spanning = parts.filter(part => part.x0 < cut && part.x1 > cut).sort(by('y0'));
    const bands = [];
    let from = -Infinity;

    for (const end of [...spanning, null]) {
      const until = end ? end.y0 : Infinity;
      const inside = parts.filter(part => !spanning.includes(part) && (part.y0 + part.y1) / 2 > from && (part.y0 + part.y1) / 2 <= until);
      const sides = [inside.filter(part => part.x1 <= cut), inside.filter(part => part.x0 >= cut)];
      bands.push({ sides, end, good: areColumns(sides) });
      from = end ? Math.max(from, end.y1) : from;
    }

    const score = sum(bands, band => band.good ? Math.min(band.sides[0].length, band.sides[1].length) : 0);

    if (score > (best?.score ?? 2)) {
      best = { score, bands };
    }
  }

  if (!best) {
    return [pieces];
  }

  const groups = [];
  let full = [];
  const flush = () => {
    if (full.length) {
      groups.push(...readingOrder(full, depth + 1));
      full = [];
    }
  };
  const flat = some => some.flatMap(part => part.pieces);

  for (const { sides, end, good } of best.bands) {
    if (good) {
      flush();
      sides.forEach(side => groups.push(...readingOrder(flat(side), depth + 1)));
    } else {
      full.push(...flat(sides.flat()));
    }

    if (end) {
      full.push(...end.pieces);
    }
  }

  flush();

  return groups;
}

/** Whether what stands left and right are columns of text, and not the cells of a table. */
function areColumns(sides) {
  if (sides.every(isProse)) {
    return true;
  }

  // Next to text that is lined up on both sides, the other column can be anything, such as a list of contents.
  return sides.every(side => side.length > 5) && sides.some(side => {
    const lines = makeLines(side.flatMap(part => part.pieces)).filter(line => line.size);
    const right = Math.max(...lines.map(line => line.x1));
    const width = right - Math.min(...lines.map(line => line.x0));
    // Numbers and dates are lined up in tables too, and there is much space before them.
    const words = line => line.text.split(/\s+/).filter(word => /\p{L}{2}/u.test(word)).length;

    return lines.length > 9 && width > 90 && median(lines.map(words)) >= 4 && lines.filter(line => right - line.x1 < 3 && line.pieces.every(piece => piece.distance < line.size * 2)).length > lines.length * 0.55;
  });
}

/** Whether these are lines of running text, and not the cells of a table. */
function isProse(parts) {
  const texts = parts.filter(part => part.words);

  if (texts.length < 3) {
    return false;
  }

  const width = Math.max(...texts.map(part => part.x1)) - Math.min(...texts.map(part => part.x0));

  return width > 90 && median(texts.map(part => part.words)) >= 4 && median(texts.map(part => part.x1 - part.x0)) > width * 0.5;
}

/** Finds tables that are drawn with lines. */
function ruledTables(page) {
  const near = (a, b) => Math.abs(a - b) <= 3;
  // Borders are often drawn cell by cell.
  const merge = (rules, along, across) => {
    const merged = [];
    rules.sort((a, b) => a[across] - b[across] || a[along + '0'] - b[along + '0']);

    for (const rule of rules) {
      const other = merged.slice(-40).find(one => Math.abs(one[across] - rule[across]) <= 1.5 && rule[along + '0'] <= one[along + '1'] + 3 && rule[along + '1'] >= one[along + '0'] - 3);

      if (other) {
        other[along + '0'] = Math.min(other[along + '0'], rule[along + '0']);
        other[along + '1'] = Math.max(other[along + '1'], rule[along + '1']);
      } else {
        merged.push({ ...rule });
      }
    }

    return merged;
  };
  const rules = page.rules.slice(0, 4000);
  const flat = merge(rules.filter(rule => rule.x1 - rule.x0 >= rule.y1 - rule.y0).map(rule => ({ x0: rule.x0, x1: rule.x1, y: (rule.y0 + rule.y1) / 2 })).filter(rule => rule.x1 - rule.x0 > 4), 'x', 'y');
  const upright = merge(rules.filter(rule => rule.x1 - rule.x0 < rule.y1 - rule.y0).map(rule => ({ y0: rule.y0, y1: rule.y1, x: (rule.x0 + rule.x1) / 2 })).filter(rule => rule.y1 - rule.y0 > 4), 'y', 'x');
  const groups = [];

  for (const rule of upright) {
    const crossing = flat.filter(other => other.y >= rule.y0 - 3 && other.y <= rule.y1 + 3 && rule.x >= other.x0 - 3 && rule.x <= other.x1 + 3);
    const found = groups.filter(group => crossing.some(other => group.flat.has(other)));
    const group = { flat: new Set(crossing), upright: [rule] };

    for (const other of found) {
      other.flat.forEach(one => group.flat.add(one));
      group.upright.push(...other.upright);
      groups.splice(groups.indexOf(other), 1);
    }

    groups.push(group);
  }

  const unique = values => values.sort((a, b) => a - b).filter((value, index, all) => !index || value - all[index - 1] > 4);
  const tables = [];

  for (const group of groups) {
    const lines = [...group.flat];
    const xs = unique([...group.upright.map(rule => rule.x), ...lines.flatMap(rule => [rule.x0, rule.x1])]);
    const ys = unique([...lines.map(rule => rule.y), ...group.upright.flatMap(rule => [rule.y0, rule.y1])]);
    const [rows, columns] = [ys.length - 1, xs.length - 1];

    if (rows < 1 || columns < 1 || rows * columns < 3 || rows * columns > 5000) {
      continue;
    }

    const wall = (x, y) => group.upright.some(rule => near(rule.x, x) && rule.y0 <= y && rule.y1 >= y);
    const floor = (x, y) => lines.some(rule => near(rule.y, y) && rule.x0 <= x && rule.x1 >= x);
    const middle = (all, index) => (all[index] + all[index + 1]) / 2;
    const taken = Array.from({ length: rows }, () => Array(columns).fill(false));
    const cells = [];

    for (let r = 0; r < rows; r++) {
      for (let c = 0; c < columns; c++) {
        if (taken[r][c]) {
          continue;
        }

        let [w, h] = [1, 1];

        while (c + w < columns && !taken[r][c + w] && !wall(xs[c + w], middle(ys, r))) {
          w++;
        }

        while (r + h < rows && !floor(middle(xs, c), ys[r + h]) && !taken[r + h][c]) {
          h++;
        }

        for (let i = r; i < r + h; i++) {
          for (let j = c; j < c + w; j++) {
            taken[i][j] = true;
          }
        }

        cells.push({ row: r, column: c, w, h, x0: xs[c], x1: xs[c + w], y0: ys[r], y1: ys[r + h], pieces: [] });
      }
    }

    tables.push({ x0: xs[0], x1: xs.at(-1), y0: ys[0], y1: ys.at(-1), rows, columns: xs, cells });
  }

  return tables.sort((a, b) => (b.x1 - b.x0) * (b.y1 - b.y0) - (a.x1 - a.x0) * (a.y1 - a.y0));
}

/** Takes the content of ruled tables out of the page, and puts the tables themselves back as one piece. */
function takeTables(page) {
  let pieces = [...page.items, ...page.objects];
  const blocks = [];

  for (const table of ruledTables(page)) {
    const inside = piece => {
      const [x, y] = [(piece.x0 + piece.x1) / 2, (top(piece) + bottom(piece)) / 2];

      return x > table.x0 && x < table.x1 && y > table.y0 && y < table.y1;
    };
    const content = pieces.filter(inside);
    const filled = table.cells.filter(cell => {
      cell.pieces = content.filter(piece => {
        const [x, y] = [(piece.x0 + piece.x1) / 2, (top(piece) + bottom(piece)) / 2];

        return x >= cell.x0 && x < cell.x1 && y >= cell.y0 && y < cell.y1;
      });

      return cell.pieces.length;
    });

    // The frame of a chart or a text box is no table, and neither is a page with a border around everything.
    if (filled.length < 2 || content.some(piece => piece.x1 - piece.x0 > (table.x1 - table.x0) * 1.05)) {
      continue;
    }

    pieces = pieces.filter(piece => !inside(piece));
    blocks.push(table);
  }

  return [...pieces, ...blocks.map(table => ({ ...table, image: true, table }))];
}

const formatOf = piece => (piece.bold ? 'b' : '') + (piece.italic ? 'i' : '') + (piece.raised === 'sup' ? '^' : piece.raised === 'sub' ? '_' : '');

/** The pieces of lines as [text, format, address], with the hyphens at the end of lines taken out. */
function toRuns(lines, words, breaks = new Set()) {
  const runs = [];
  const add = (text, piece) => {
    const format = formatOf(piece);
    const last = runs.at(-1);

    if (Array.isArray(last) && last[1] === format && (last[2] || '') === (piece.href || '')) {
      last[0] += text;
    } else {
      runs.push([text, format, piece.href || '']);
    }
  };

  lines.forEach((line, index) => {
    line.pieces.forEach((piece, position) => {
      if (piece.image) {
        runs.push({ image: piece });

        return;
      }

      if (piece.note) {
        runs.push({ note: piece.note });

        return;
      }

      let text = piece.text;

      if (position === 0 && index) {
        const last = runs.at(-1);

        if (breaks.has(line)) {
          runs.push({ br: true });
        } else if (Array.isArray(last)) {
          const end = last[0].match(/([\p{L}\p{N}]+)([-\u00AD\u2010])$/u);
          const start = text.match(/^\p{Ll}[\p{L}]*/u);

          if (end && start && !/^(en|of|und|oder|and|or|et|ou)$/.test(start[0]) && !words.has((end[1] + '-' + start[0]).toLowerCase())) {
            last[0] = last[0].slice(0, -1);
          } else if (!(end && end[2] !== '\u00AD' && /^[\p{Lu}\p{N}]/u.test(text)) && (!end || !start || /^(en|of|und|oder|and|or|et|ou)$/.test(start[0]))) {
            // Names such as Zuid-Holland and years such as 2026-2027 keep their hyphen, without a space.
            text = ' ' + text;
          }
        }
      } else if (piece.gap && position) {
        text = ' ' + text;
      }

      // The space before a link or a bold word is not a part of it.
      if (text.startsWith(' ') && Array.isArray(runs.at(-1))) {
        const last = runs.at(-1);

        if (last[1] !== formatOf(piece) || last[2] !== (piece.href || '')) {
          add(' ', { text: ' ' });
          text = text.trimStart();
        }
      }

      add(text, piece);
    });
  });

  return runs;
}

/** Tables without lines: text that stands in columns on several lines after each other. */
function looseTable(lines, start) {
  const rows = [];
  const columns = [];

  for (let i = start; i < lines.length; i++) {
    const line = lines[i];
    const parts = segments(line);

    if (line.pieces.some(piece => piece.table) || BULLET.test(line.text) || NUMBER.test(line.text) || LEADERS.test(line.text)) {
      break;
    }

    if (i > start && line.y0 - lines[i - 1].y1 > line.size * 2) {
      break;
    }

    // One piece can be the rest of the cell above it, but not more often than there are rows.
    if (parts.length < 2) {
      const column = columns.find(one => parts[0].x0 >= one.x0 - 3 && parts[0].x1 <= one.x1 + 3);

      if (!column || !rows.length || column === columns[0] || rows.at(-1).extra) {
        break;
      }

      rows.at(-1).extra = true;
      rows.at(-1).parts.push(parts[0]);
      rows.at(-1).end = i;
      continue;
    }

    const next = columns.map(column => ({ ...column }));

    for (const part of parts) {
      const touching = next.filter(column => part.x0 < column.x1 + 3 && part.x1 > column.x0 - 3);

      if (touching.length > 1) {
        next.length = 0;
        break;
      }

      if (touching.length) {
        touching[0].x0 = Math.min(touching[0].x0, part.x0);
        touching[0].x1 = Math.max(touching[0].x1, part.x1);
      } else {
        next.push({ x0: part.x0, x1: part.x1 });
      }
    }

    next.sort(by('x0'));

    if (!next.length || next.some((column, index) => index && column.x0 < next[index - 1].x1 + 3)) {
      break;
    }

    columns.splice(0, columns.length, ...next);
    rows.push({ parts, end: i });
  }

  const cells = sum(rows, row => row.parts.length);

  if (rows.length < 3 || columns.length < 2 || cells < rows.length * columns.length * 0.6) {
    return null;
  }

  return {
    end: rows.at(-1).end,
    rows: rows.map(row => columns.map(column => row.parts.filter(part => part.x0 >= column.x0 - 3 && part.x1 <= column.x1 + 3))),
  };
}

/**
 * Tables without lines in a scan. There the place of every word is known, but the space between two columns can be hardly
 * wider than a space in a sentence. What gives a table away is that the words below each other start or end at one place.
 */
function alignedTable(lines, start) {
  let best = null;
  const taken = [];

  for (let i = start; i < Math.min(lines.length, start + 80); i++) {
    const line = lines[i];
    const before = lines[i - 1];

    if (
      !line.pieces.length || line.pieces.some(piece => piece.image || !piece.recognised) || BULLET.test(line.text) || NUMBER.test(line.text) || LEADERS.test(line.text)
      || (i > start && line.y - before.y > line.size * 3.2) || Math.abs(line.size - lines[start].size) > line.size * 0.25
    ) {
      break;
    }

    taken.push(line);
    const columns = [];

    for (const piece of taken.flatMap(one => one.pieces).sort(by('x0'))) {
      const last = columns.at(-1);

      if (last && piece.x0 < last.x1 + line.size * 0.3) {
        last.x1 = Math.max(last.x1, piece.x1);
      } else {
        columns.push({ x0: piece.x0, x1: piece.x1 });
      }
    }

    if (columns.length < 2) {
      break;
    }

    if (taken.length > 2) {
      const rows = taken.map(one => columns.map(column => one.pieces.filter(piece => piece.x0 >= column.x0 && piece.x1 <= column.x1)));

      if (rows.every((row, index) => isRow(row, index, line.size)) && columns.every((_, index) => isColumn(rows, index, line.size))) {
        best = { rows, end: i };
      }
    }
  }

  if (!best) {
    return null;
  }

  const rows = [];

  best.rows.forEach((row, index) => {
    const line = taken[index];

    // The rest of a cell that is more than one line high.
    if (!row[0].length && rows.length && line.y - taken[index - 1].y < line.size * 1.5) {
      row.forEach((cell, column) => {
        if (cell.length) {
          rows.at(-1)[column].push({ pieces: cell, text: '' });
        }
      });
    } else {
      rows.push(row.map(cell => cell.length ? [{ pieces: cell, text: '' }] : []));
    }
  });

  return rows.length > 2 ? { rows, end: best.end } : null;
}

/** Whether a line can be a row, and not the text above or below the table. */
function isRow(row, index, size) {
  const cells = row.filter(cell => cell.length);

  if (cells.length < 2) {
    return index > 0 && !row[0].length;
  }

  return cells.some((cell, column) => column && cell[0].x0 - cells[column - 1].at(-1).x1 > size * 0.42);
}

/** Whether the words of a column stand straight below each other, with the head of the column as the only exception. */
function isColumn(rows, index, size) {
  const cells = rows.map(row => row[index]).filter(cell => cell.length).map(cell => [cell[0].x0, cell.at(-1).x1]);

  if (cells.length < Math.max(3, rows.length * 0.5)) {
    return false;
  }

  const places = [cells.map(cell => cell[0]), cells.map(cell => cell[1]), cells.map(cell => (cell[0] + cell[1]) / 2)];
  const straight = Math.max(...places.map(all => all.filter(x => Math.abs(x - median(all)) < size * 0.35).length));
  const gaps = index ? rows.filter(row => row[index].length).map(row => {
    const before = row.slice(0, index).filter(cell => cell.length).at(-1);

    return before ? row[index][0].x0 - before.at(-1).x1 : Infinity;
  }) : [];

  return straight >= Math.max(3, cells.length * 0.75, cells.length < 6 ? cells.length - 1 : 0) && (!index || median(gaps) > size * 0.8);
}

function tableBlock(piece, words) {
  const { table } = piece;
  const rows = Array.from({ length: table.rows }, () => []);

  for (const cell of table.cells) {
    const lines = makeLines(cell.pieces);
    const right = Math.max(...lines.map(line => line.x1), cell.x1 - 8);
    const breaks = new Set(lines.filter((line, index) => index && isBreak(lines[index - 1], line, right)));
    rows[cell.row].push({ runs: toRuns(lines, words, breaks), w: cell.w, h: cell.h });
  }

  return { type: 'table', rows: rows.filter(row => row.length), columns: table.columns };
}

/** Whether the writer ended the line before this one: the first word of this line would have fitted behind it. */
function isBreak(before, line, right, end = before.x1) {
  const first = line.pieces[0];

  if (!first?.text || !before.pieces.at(-1).text) {
    return true;
  }

  const word = first.text.trimStart().split(/\s/)[0];
  const width = (first.x1 - first.x0) * word.length / Math.max(1, first.text.length);

  return end + Math.max(width + line.size * 0.6, line.size * 1.4) < right;
}

/** Where the lines end. In a column with straight sides, one line that sticks out does not count. */
function rightSide(lines) {
  const ends = lines.map(line => line.x1);
  const straight = ends.find(end => lines.length > 5 && ends.filter(other => Math.abs(other - end) < 1.5).length > lines.length * 0.4);

  return straight ?? Math.max(...ends);
}

const allBold = line => line.pieces.every(piece => piece.image || piece.bold || !/[\p{L}\p{N}]/u.test(piece.text)) && /\p{L}/u.test(line.text);

/** Turns the lines of one column into blocks. */
function toBlocks(pieces, context) {
  const { body, levels, tagged, words } = context;
  // Tables and large pictures are blocks of their own; small pictures can stand between words.
  const large = pieces.filter(piece => piece.image && (piece.table || piece.y1 - piece.y0 > body * 2.6));
  const lines = [...makeLines(pieces.filter(piece => !large.includes(piece))), ...large.map(piece => ({ pieces: [piece], ...piece, y: piece.y1, size: 0, text: '', large: piece }))].sort((a, b) => a.y0 - b.y0);
  const texts = lines.filter(line => line.size);
  const left = Math.min(...texts.map(line => line.x0));
  const right = rightSide(texts);
  const share = (key, side) => texts.filter(line => Math.abs(line[key] - side) < 2).length / texts.length;
  // Text that is lined up on the right starts everywhere.
  const flushRight = texts.length > 3 && share('x1', right) > 0.8 && share('x0', left) < 0.3 && share('x0', median(texts.map(line => line.x0))) < 0.4;
  const end = line => flushRight ? left + line.x1 - line.x0 : line.x1;
  const steps = texts.slice(1).map((line, index) => (line.y - texts[index].y) / line.size).filter(step => step > 0.8 && step < 2.6);
  // The normal distance between lines is the smallest one that occurs often.
  const sorted = steps.sort((a, b) => a - b);
  const own = sorted.length ? Math.min(sorted[sorted.length < 8 ? 0 : Math.floor(sorted.length * 0.3)], 2.1) : 1.25;
  // A few lines, such as on the last page, do not tell what is normal; the pages before do.
  const leading = sorted.length < 8 && context.leading ? Math.min(own, context.leading) : own;

  if (sorted.length >= 8) {
    context.leading = own;
  }

  const blocks = [];
  let current = null;
  let before = null;
  const close = () => {
    if (current) {
      blocks.push(finish(current, left, right, words));
    }

    current = null;
  };

  for (let i = 0; i < lines.length; i++) {
    const line = lines[i];

    if (line.large) {
      close();
      blocks.push(line.large.table ? tableBlock(line.large, words) : { type: 'image', image: line.large });
      before = null;
      continue;
    }

    if (!line.text && !line.pieces.some(piece => piece.image)) {
      continue;
    }

    const heading = headingLevel(line, context);

    if (!heading) {
      const table = alignedTable(lines, i) || (segments(line).length > 1 ? looseTable(lines, i) : null);

      if (table) {
        close();
        blocks.push({
          type: 'table',
          rows: table.rows.map(row => row.map(parts => ({ runs: toRuns(parts, words), w: 1, h: 1 }))),
        });
        i = table.end;
        before = null;
        continue;
      }
    }

    // A heading of a chapter often starts with a number too.
    const bullet = heading ? null : line.text.match(BULLET);
    const number = heading || bullet ? null : line.text.match(NUMBER);
    const letter = heading || bullet || number ? null : line.text.match(LETTER);
    // A dash or an o can also be the start of a sentence.
    const marker = bullet && !/^§\s*\d/.test(line.text) && (!/^[-–—*o§]/.test(bullet[0]) || (line.pieces.length > 1 && line.pieces[1].distance > 1.5) || /^[-–*]\s/.test(line.text)) ? bullet : number || letter;
    const step = before ? (line.y - before.y) / Math.max(line.size, before.size) : Infinity;
    const far = step > leading * 1.22 + 0.05;
    const sameSize = before && Math.abs(line.size - before.size) < 0.6;
    let join = current && !marker && !far && (sameSize || before.pieces.every(piece => piece.image)) && current.heading === heading;

    if (join) {
      // A sentence that is not finished goes on, also when the line is a bit short.
      const filled = (end(before) - left) / (right - left);
      const unfinished = !/[.!?:;]$/.test(before.text) && (/^\p{Ll}/u.test(line.text) ? filled > 0.5 : filled > 0.85);
      const broken = !(unfinished && !heading) && isBreak(before, line, right, end(before));
      const indented = flushRight ? false : current.marker ? line.x0 < current.textX - 3 && line.x0 <= current.x0 + 3 && current.lines.length === 1 && broken : line.x0 > before.x0 + line.size * 0.8 && line.x0 < before.x0 + line.size * 4 && !isCentered(line, left, right);

      if (current.marker && line.x0 < current.x0 - 3) {
        join = false;
      } else if (indented && !heading) {
        join = false;
      } else if (broken) {
        // Short lines under each other, such as an address, are one block. After a sentence it is a new paragraph.
        if (current.lines.length > 1 && !current.breaks.size && !heading) {
          join = false;
        } else if (!heading || allBold(line) !== allBold(before)) {
          if (allBold(before) !== allBold(line) || (before.x1 - left) > (right - left) * 0.75) {
            join = false;
          } else {
            current.breaks.add(line);
          }
        }
      }
    }

    if (join) {
      current.lines.push(line);
    } else {
      close();
      current = { lines: [line], breaks: new Set(), heading, x0: line.x0, marker: null };

      if (marker) {
        const text = line.pieces.find((piece, index) => index && !BULLET.test(piece.text) && !NUMBER.test(piece.text) && !LETTER.test(piece.text)) || line.pieces[0];
        current.marker = { length: marker[0].length, ordered: marker !== bullet, number: number ? Number(number[1]) : 0, letter: marker === letter && letter ? letter[1] : '' };
        current.textX = text === line.pieces[0] ? line.x0 + line.size : text.x0;
      }
    }

    before = line;
  }

  close();

  return blocks;

  function headingLevel(line) {
    if (tagged) {
      const roles = line.pieces.map(piece => piece.role || 0);

      // The large title above everything mostly has no role of its own.
      if (!context.started && roles.every(role => !role) && line.size >= body * 1.4) {
        return 1;
      }

      context.started = true;

      return roles.every(role => role === roles[0]) ? roles[0] : 0;
    }

    return levels.get(Math.round(line.size * 2) / 2) && line.text.length < 200 && /[\p{L}\p{N}]/u.test(line.text) ? levels.get(Math.round(line.size * 2) / 2) : 0;
  }
}

function isCentered(line, left, right) {
  const [before, after] = [line.x0 - left, right - line.x1];

  return before > line.size * 2 && after > line.size * 2 && Math.abs(before - after) < line.size * 1.5;
}

function finish(block, left, right, words) {
  const { lines, breaks, heading, marker } = block;
  const runs = toRuns(lines, words, breaks);
  const common = { runs, x0: block.x0, lines, last: lines.at(-1), right };

  if (heading) {
    return { type: 'heading', level: heading, ...common };
  }

  if (marker) {
    let rest = marker.length;

    // The marker can be in more than one piece.
    while (rest > 0 && Array.isArray(runs[0])) {
      const cut = Math.min(rest, runs[0][0].length);
      runs[0][0] = runs[0][0].slice(cut);
      rest -= cut;

      if (!runs[0][0]) {
        runs.shift();
      }
    }

    if (Array.isArray(runs[0])) {
      runs[0][0] = runs[0][0].trimStart();
    }

    return { type: 'item', ordered: marker.ordered, number: marker.number, letter: marker.letter, ...common };
  }

  if (lines.every(line => line.pieces.every(piece => piece.image))) {
    return { type: 'images', ...common };
  }

  return { type: 'paragraph', align: lines.every(line => isCentered(line, left, right)) ? 'center' : '', ...common };
}

/** Takes out the lines and pictures that stand on the same place on many pages. */
function dropRepeated(pages) {
  const seen = new Map();
  const spots = [];

  pages.forEach((page, index) => {
    const lines = makeLines(page.items);
    const edge = lines.filter(line => line.y < page.height * 0.13 || line.y > page.height * 0.88);

    for (const line of edge) {
      const key = line.text.replace(/\d+/g, '#') + '|' + Math.round(line.y / 6);
      spots.push({ page, line, keys: [key, key.replace(/\d+$/, y => Number(y) + 1), key.replace(/\d+$/, y => Number(y) - 1)] });
      seen.set(key, (seen.get(key) || new Set()).add(index));
    }

    for (const object of page.objects) {
      const key = 'image' + [object.x0, object.y0, object.x1, object.y1].map(Math.round).join();
      spots.push({ page, object, keys: [key] });
      seen.set(key, (seen.get(key) || new Set()).add(index));
    }
  });

  for (const { page, line, object, keys } of spots) {
    const count = Math.max(...keys.map(key => seen.get(key)?.size || 0));
    const needed = object ? Math.max(3, pages.length * 0.3) : Math.max(2, Math.min(4, pages.length * 0.3));

    if (count >= needed && object) {
      page.objects = page.objects.filter(one => one !== object);
    } else if (line && (count >= needed || (PAGE_NUMBER.test(line.text) && (count > 1 || line.text.length < 3) && isOuter(page, line)))) {
      page.items = page.items.filter(item => !line.pieces.includes(item));
    }
  }

  function isOuter(page, line) {
    return page.items.every(item => item.y >= line.y - 2) || page.items.every(item => item.y <= line.y + 2);
  }
}

/** Footnotes: small text at the bottom of the page that starts with a number that also stands raised in the text. */
function takeNotes(page, body) {
  const lines = makeLines(page.items);
  const raised = new Map();

  for (const line of lines) {
    line.pieces.forEach((piece, index) => {
      if (index && piece.raised === 'sup' && /^\d{1,3}$/.test(piece.text.trim())) {
        raised.set(piece.text.trim(), piece);
      }
    });
  }

  if (!raised.size) {
    return [];
  }

  const first = lines.findIndex((line, index) => {
    const match = line.text.match(/^(\d{1,3})\s*\D/);

    return match && raised.has(match[1]) && line.y > page.height * 0.4 && raised.get(match[1]).y < line.y - 5 && (line.pieces[0].raised === 'sup' || lines.slice(index).every(other => other.size < body * 0.95));
  });

  if (first < 0) {
    return [];
  }

  const notes = [];

  for (const line of lines.slice(first)) {
    const match = line.text.match(/^(\d{1,3})\s*\D/);

    if (match && raised.has(match[1]) && !notes.some(note => note.number === match[1])) {
      notes.push({ number: match[1], lines: [line], mark: raised.get(match[1]) });
    } else {
      notes.at(-1).lines.push(line);
    }
  }

  const used = new Set(lines.slice(first).flatMap(line => line.pieces));
  page.items = page.items.filter(item => !used.has(item));

  return notes;
}

const textOf = runs => runs.map(run => Array.isArray(run) ? run[0] : ' ').join('');

/** @returns {{type: string}[]} The blocks of the whole document. */
export function layout(pages) {
  dropRepeated(pages);
  const items = pages.flatMap(page => page.items);

  if (!items.length) {
    return pages.flatMap(page => page.objects.map(image => ({ type: 'image', image })));
  }

  const body = common(items, item => Math.round(item.size * 2) / 2);
  const words = new Set(items.flatMap(item => item.text.toLowerCase().match(/[\p{L}\p{N}]+-[\p{L}\p{N}]+/gu) || []));
  const tagged = items.some(item => item.role);
  const sizes = new Map();

  if (!tagged) {
    const sizesUsed = new Map();

    for (const page of pages) {
      for (const line of makeLines(page.items)) {
        const size = Math.round(line.size * 2) / 2;

        if (size >= body * 1.12 && size >= body + 1 && /\p{L}{2}/u.test(line.text)) {
          sizesUsed.set(size, (sizesUsed.get(size) || 0) + 1);
        }
      }
    }

    [...sizesUsed.keys()].sort((a, b) => b - a).forEach((size, index) => sizes.set(size, Math.min(5, index + 1)));
  }

  const context = { body, levels: sizes, tagged, words };
  const blocks = [];

  for (const page of pages) {
    const notes = takeNotes(page, body);

    for (const note of notes) {
      const runs = toRuns(note.lines, words);
      runs[0][0] = runs[0][0].replace(/^\s*\d+\s*/, '');
      note.mark.note = runs;
    }

    const groups = readingOrder(takeTables(page));
    groups.forEach((group, index) => {
      const made = toBlocks(group, context);

      if (made.length && blocks.length) {
        connect(blocks, made, index === 0);
      }

      blocks.push(...made);
    });
  }

  markLists(blocks);

  return dropContents(boldHeadings(blocks, tagged, sizes.size));
}

/** Joins what continues in the next column or on the next page. */
function connect(blocks, made) {
  const last = blocks.at(-1);
  const next = made[0];

  if (last.type === 'table' && next.type === 'table' && last.columns && next.columns?.length === last.columns.length && next.columns.every((x, index) => Math.abs(x - last.columns[index]) < 4)) {
    const same = JSON.stringify(last.rows[0].map(cell => textOf(cell.runs))) === JSON.stringify(next.rows[0].map(cell => textOf(cell.runs)));
    last.rows.push(...next.rows.slice(same ? 1 : 0));
    made.shift();

    return;
  }

  if (!['paragraph', 'item'].includes(last.type) || next.type !== 'paragraph' || last.align || next.align || !last.last.size || Math.abs(last.last.size - next.lines[0].size) > 0.6) {
    return;
  }

  const [end, start] = [textOf(last.runs).trimEnd(), textOf(next.runs).trimStart()];

  if (/[.!?:;]["'”’)]*$/.test(end) || !/^[\p{Ll}\p{N}("'“‘]/u.test(start) || last.last.x1 < last.right - last.last.size * 6) {
    return;
  }

  const hyphen = /\p{L}[-\u00AD\u2010]$/u.test(end) && /^\p{Ll}/u.test(start);

  if (hyphen && Array.isArray(last.runs.at(-1))) {
    last.runs.at(-1)[0] = last.runs.at(-1)[0].trimEnd().slice(0, -1);
  } else if (!/[\p{L}\p{N}][-\u2010]$/u.test(end) || !/^[\p{Lu}\p{N}]/u.test(start)) {
    last.runs.push([' ', '', '']);
  }

  last.runs.push(...next.runs);
  last.last = next.last;
  last.right = next.right;
  made.shift();
}

/** Gives list items their level, by how far they are from the side. */
function markLists(blocks) {
  let stack = [];
  let last = [];

  for (const block of blocks) {
    if (block.type !== 'item') {
      // Text and pictures between items do not end a numbered list.
      if (block.type === 'heading') {
        stack = [];
        last = [];
      }

      continue;
    }

    while (stack.length && stack.at(-1) > block.x0 + 5) {
      stack.pop();
    }

    if (!stack.length || stack.at(-1) < block.x0 - 5) {
      stack.push(block.x0);
    }

    block.level = stack.length - 1;
    last.length = Math.min(last.length, stack.length);

    // An i is the ninth letter, or the first Roman number.
    if (block.letter) {
      const letter = block.letter.length === 1 ? block.letter.charCodeAt(0) - 96 : 0;
      const roman = ROMAN.indexOf(block.letter) + 1;
      const next = (last[block.level] || 0) + 1;
      block.number = roman && (roman === next || !letter) ? roman : letter;
    }

    last[block.level] = block.number;
  }
}

/** Many writers make a line bold instead of choosing a heading. */
function boldHeadings(blocks, tagged, levels) {
  if (tagged) {
    return blocks;
  }

  blocks.forEach((block, index) => {
    const next = blocks[index + 1];

    if (
      block.type === 'paragraph' && block.lines.length <= 2 && !block.breaks && block.lines.every(allBold)
      && !block.runs.some(run => !Array.isArray(run)) && textOf(block.runs).trim().length < 100
      && !/[.,;:!?]$/.test(textOf(block.runs).trim()) && next && !(next.lines?.every(allBold))
    ) {
      block.type = 'heading';
      block.level = Math.min(5, levels + 1);
    }
  });

  return blocks;
}

/** A table of contents is of no use without pages. */
function dropContents(blocks) {
  const is = block => ['paragraph', 'item', 'heading'].includes(block.type) && block.lines.some(line => LEADERS.test(line.text));
  const count = blocks.filter(is).length;

  if (count < 3 && !blocks.some(block => is(block) && block.lines.length > 2)) {
    return blocks;
  }

  return blocks.filter((block, index) => !is(block) && !(is(blocks[index + 1] || {}) && /^(contents|table of contents|inhoud|inhoudsopgave|inhaltsverzeichnis|inhalt)$/i.test(textOf(block.runs || []).trim())));
}
