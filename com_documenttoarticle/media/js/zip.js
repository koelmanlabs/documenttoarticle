/**
 * Makes a zip archive without compression.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

const table = Uint32Array.from({ length: 256 }, (_, value) => {
  for (let i = 0; i < 8; i++) {
    value = value & 1 ? (value >>> 1) ^ 0xEDB88320 : value >>> 1;
  }

  return value;
});

function checksum(data) {
  let crc = 0xFFFFFFFF;

  for (const byte of data) {
    crc = table[(crc ^ byte) & 255] ^ (crc >>> 8);
  }

  return (crc ^ 0xFFFFFFFF) >>> 0;
}

/** @param {{name: string, data: Uint8Array}[]} files */
export function zip(files) {
  const [parts, index] = [[], []];
  let offset = 0;
  const header = (signature, fields) => {
    const view = new DataView(new ArrayBuffer(4 + fields.reduce((total, [size]) => total + size, 0)));
    view.setUint32(0, signature, true);
    let at = 4;

    for (const [size, value] of fields) {
      view[size === 2 ? 'setUint16' : 'setUint32'](at, value, true);
      at += size;
    }

    return new Uint8Array(view.buffer);
  };

  for (const { name, data } of files) {
    const label = new TextEncoder().encode(name);
    // Version, flags, method, time, date (1 January 1980), checksum, sizes, length of the name, extra.
    const fields = [[2, 20], [2, 0], [2, 0], [2, 0], [2, 33], [4, checksum(data)], [4, data.length], [4, data.length], [2, label.length], [2, 0]];
    const local = header(0x04034B50, fields);
    parts.push(local, label, data);
    index.push(header(0x02014B50, [[2, 20], ...fields, [2, 0], [2, 0], [2, 0], [4, 0], [4, offset]]), label);
    offset += local.length + label.length + data.length;
  }

  const size = index.reduce((total, part) => total + part.length, 0);
  parts.push(...index, header(0x06054B50, [[2, 0], [2, 0], [2, files.length], [2, files.length], [4, size], [4, offset], [2, 0]]));
  const all = new Uint8Array(parts.reduce((total, part) => total + part.length, 0));
  let at = 0;

  for (const part of parts) {
    all.set(part, at);
    at += part.length;
  }

  return all;
}
