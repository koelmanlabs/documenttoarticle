/**
 * Puts the content of a document in the editor from which this window was opened.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

const { isPdf, readPdf, explain, say } = await import('./pdf-file.js' + new URL(import.meta.url).search);
const { editor, limit } = Joomla.getOptions('com_documenttoarticle');
const form = document.getElementById('document-form');
const field = document.getElementById('jform_document');
const status = document.getElementById('document-status');
const button = form.querySelector('button[type=submit]');

const convert = async file => {
  const data = new FormData(form);

  if (await isPdf(file)) {
    try {
      data.set('jform[document]', await readPdf(file, status));
    } catch (error) {
      console.error(error);
      throw new Error(explain(error));
    }
  } else if (limit && file.size > limit) {
    throw new Error(say('ERROR_UPLOAD_SIZE'));
  }

  status.hidden = false;
  status.textContent = say('INSERT_BUSY');
  let reply;

  try {
    reply = await (await fetch(form.action, { method: 'POST', body: data })).json();
  } catch (error) {
    console.error(error);
    throw new Error(say('INSERT_FAILED'));
  }

  if (!reply.success) {
    throw new Error(reply.message);
  }

  return reply.data;
};

form.addEventListener('submit', async event => {
  if (event.defaultPrevented) {
    return;
  }

  event.preventDefault();

  if (button.disabled || !field.files[0]) {
    return;
  }

  button.disabled = true;
  Joomla.removeMessages();

  try {
    const { html, warnings } = await convert(field.files[0]);
    const site = window.parent.Joomla;
    site.editors.instances[editor].replaceSelection(html);
    site.renderMessages({ message: [say('INSERT_DONE')], ...(warnings.length ? { warning: warnings } : {}) });
    site.Modal.getCurrent().close();
  } catch (error) {
    Joomla.renderMessages({ error: [error.message] });
  }

  status.hidden = true;
  button.disabled = false;
});

button.disabled = false;
