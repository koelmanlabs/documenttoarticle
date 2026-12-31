/**
 * Reads a PDF before the form is sent.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 2 or later
 */

const { isPdf, readPdf, explain } = await import('./pdf-file.js' + new URL(import.meta.url).search);
const form = document.getElementById('document-form');
const field = document.getElementById('jform_document');
const status = document.getElementById('document-status');

let pdf = null;

field.addEventListener('change', async () => {
  const file = field.files[0];
  pdf = file && await isPdf(file) ? file : null;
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
    const content = await readPdf(file, status);
    const files = new DataTransfer();
    files.items.add(content);
    field.files = files.files;
    form.submit();
  } catch (error) {
    console.error(error);
    Joomla.renderMessages({ error: [explain(error)] });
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
