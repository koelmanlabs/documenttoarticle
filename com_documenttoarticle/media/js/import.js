/**
 * Reads a PDF before the form is sent, and sends what is in it instead of the PDF itself.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 2 or later
 */

const version = new URL(import.meta.url).search;
const { width, limit } = Joomla.getOptions('com_documenttoarticle');
const form = document.getElementById('document-form');
const field = document.getElementById('jform_document');
const status = document.getElementById('document-status');
const say = (key, ...values) => values.reduce((text, value) => text.replace(/%[ds]/, value), Joomla.Text._('COM_DOCUMENTTOARTICLE_' + key));

let pdf = null;

// A PDF can have another name.
field.addEventListener('change', async () => {
  const file = field.files[0];
  pdf = file && new TextDecoder().decode(await file.slice(0, 5).arrayBuffer()) === '%PDF-' ? file : null;
});

form.addEventListener('submit', async event => {
  const file = field.files[0];

  if (event.defaultPrevented || !file || (file !== pdf && !/\.pdf$/i.test(file.name))) {
    return;
  }

  event.preventDefault();

  if (form.dataset.busy) {
    return;
  }

  form.dataset.busy = '1';
  const button = form.querySelector('button[type=submit]');
  button.disabled = true;

  try {
    Joomla.removeMessages();
    status.hidden = false;
    status.textContent = say('PDF_START');
    const { read } = await import('./pdf-reader.js' + version);
    const options = {
      width,
      progress: (page, pages) => { status.textContent = say('PDF_PROGRESS', page, pages); },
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

    const files = new DataTransfer();
    files.items.add(new File([result.file], file.name, { type: 'application/octet-stream' }));
    field.files = files.files;
    form.submit();
  } catch (error) {
    console.error(error);
    const known = { PASSWORD: 'ERROR_PASSWORD', DAMAGED: 'ERROR_DAMAGED', TOO_LONG: 'ERROR_TOO_LONG', SCANNED: 'ERROR_PDF_SCANNED' };
    Joomla.renderMessages({ error: [say(error.code || known[error.message] || 'ERROR_PDF_FAILED')] });
    status.hidden = true;
    delete form.dataset.busy;
    button.disabled = false;
  }
});

// Back in the browser shows the page as it was left.
window.addEventListener('pageshow', () => {
  delete form.dataset.busy;
  form.querySelector('button[type=submit]').disabled = false;
  status.hidden = true;
});
