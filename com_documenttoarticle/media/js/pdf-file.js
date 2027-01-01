/**
 * Reads a PDF in the browser, and makes a file of what is in it to send instead of the PDF itself.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

const version = new URL(import.meta.url).search;
const { width, limit, ocr, pdf } = Joomla.getOptions('com_documenttoarticle');
const known = { PASSWORD: 'ERROR_PASSWORD', DAMAGED: 'ERROR_DAMAGED', TOO_LONG: 'ERROR_TOO_LONG', SCANNED: ocr ? 'ERROR_PDF_UNREADABLE' : 'ERROR_PDF_SCANNED' };

export const say = (key, ...values) => values.reduce((text, value) => text.replace(/%[ds]/, value), Joomla.Text._('COM_DOCUMENTTOARTICLE_' + key));

/** What to tell the user about an error of readPdf. */
export const explain = error => say(error.code || known[error.message] || 'ERROR_PDF_FAILED');

/** Whether a file is a PDF. It can have another name. */
export const isPdf = async file => /\.pdf$/i.test(file.name) || new TextDecoder().decode(await file.slice(0, 5).arrayBuffer()) === '%PDF-';

export const readPdf = async (file, status) => {
  if (!pdf) {
    throw Object.assign(new Error(), { code: 'ERROR_TYPE_OFF' });
  }

  status.hidden = false;
  status.textContent = say('PDF_START');
  const { read } = await import('./pdf-reader.js' + version);
  const options = {
    width,
    progress: (page, pages, recognising) => { status.textContent = say(recognising ? 'PDF_RECOGNISING' : 'PDF_PROGRESS', page, pages); },
    recogniser: ocr && (async () => (await import(ocr.script)).start(ocr.languages)),
    pageName: page => say('PDF_PAGE', page),
  };
  let result = await read(await file.arrayBuffer(), options);

  // Smaller pictures may still fit.
  if (limit && result.file.length > limit) {
    result = await read(await file.arrayBuffer(), { ...options, width: Math.min(width || 800, 800) });
  }

  if (limit && result.file.length > limit) {
    throw Object.assign(new Error(), { code: 'ERROR_UPLOAD_SIZE' });
  }

  return new File([result.file], file.name, { type: 'application/octet-stream' });
};
