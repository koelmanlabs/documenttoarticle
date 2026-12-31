/**
 * Reads a PDF before the form is sent.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

const { isPdf, readPdf, explain, say } = await import('./pdf-file.js' + new URL(import.meta.url).search);
const { limit } = Joomla.getOptions('com_documenttoarticle');
const form = document.getElementById('document-form');
const field = document.getElementById('jform_document');
const status = document.getElementById('document-status');

let pdf = null;

field.addEventListener('change', async () => {
  const file = field.files[0];
  pdf = file && await isPdf(file) ? file : null;
});

// Somebody who goes back to this page gets it as it was left.
window.addEventListener('pageshow', event => {
  if (event.persisted) {
    delete form.dataset.busy;
    form.querySelector('button[type=submit]').disabled = false;
    status.hidden = true;
  }
});

form.addEventListener('submit', async event => {
  const file = field.files[0];

  if (event.defaultPrevented || !file) {
    return;
  }

  // Twice on the button would make two articles.
  if (form.dataset.busy) {
    event.preventDefault();

    return;
  }

  const button = form.querySelector('button[type=submit]');

  if (file !== pdf && !/\.pdf$/i.test(file.name)) {
    // The server throws everything away when a file is too large, and then cannot tell what is wrong.
    if (limit && file.size > limit) {
      event.preventDefault();
      Joomla.renderMessages({ error: [say('ERROR_UPLOAD_SIZE')] });

      return;
    }

    form.dataset.busy = '1';
    button.disabled = true;
    status.hidden = false;
    status.textContent = say('INSERT_BUSY');

    return;
  }

  event.preventDefault();
  form.dataset.busy = '1';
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
