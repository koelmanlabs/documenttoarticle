/**
 * Reads a PDF before the form is sent, and sends several documents one after the other.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

const { isPdf, readPdf, explain, say } = await import('./pdf-file.js' + new URL(import.meta.url).search);
const { convertAll } = await import('./batch.js' + new URL(import.meta.url).search);
const { limit } = Joomla.getOptions('com_documenttoarticle');
const form = document.getElementById('document-form');
const field = document.getElementById('jform_document');
const status = document.getElementById('document-status');

const title = document.getElementById('jform_title');
const isNew = () => !form.querySelector('[name="jform[target]"][value=existing]').checked;

let pdf = null;

// Several documents can only become new articles, each with its own title.
const adapt = () => {
  const many = isNew() && field.files.length > 1;
  field.multiple = isNew() || field.files.length > 1;
  document.getElementById('document-many').hidden = !isNew();
  title.disabled = many;
  status.hidden = !many;
  status.textContent = many ? say('MANY_CHOSEN', field.files.length) : '';
};

form.addEventListener('change', adapt);
adapt();

field.addEventListener('change', async () => {
  const file = field.files[0];
  pdf = file && await isPdf(file) ? file : null;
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

  if (field.files.length > 1) {
    event.preventDefault();
    Joomla.removeMessages();

    if (!isNew()) {
      Joomla.renderMessages({ error: [say('MANY_ONE')] });

      return;
    }

    form.dataset.busy = '1';
    button.disabled = true;
    await convertAll(form, field, status);
    delete form.dataset.busy;
    button.disabled = false;
    title.disabled = false;

    return;
  }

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
window.addEventListener('pageshow', event => {
  if (!event.persisted) {
    adapt();

    return;
  }

  delete form.dataset.busy;
  form.querySelector('button[type=submit]').disabled = false;
  status.hidden = true;
});
