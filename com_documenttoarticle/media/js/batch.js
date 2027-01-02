/**
 * Makes an article of each of the chosen documents. They go to the server one by one, so that many documents need no
 * more time or memory there than one.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

const { isPdf, readPdf, explain, say } = await import('./pdf-file.js' + new URL(import.meta.url).search);
const { showFiles } = await import('./drop.js' + new URL(import.meta.url).search);
const { limit } = Joomla.getOptions('com_documenttoarticle');
const list = document.getElementById('document-list');
const progress = document.getElementById('document-progress');
const stop = document.getElementById('document-stop');

const element = (name, className, text = '') => Object.assign(document.createElement(name), { className, textContent: text });

const icons = { waiting: 'icon-clock', busy: 'icon-spinner icon-spin', done: 'icon-check-circle', failed: 'icon-times-circle' };

const mark = (row, state) => {
  row.dataset.state = state;
  row.querySelector('.dta-state').firstChild.className = icons[state];
};

const addRow = file => {
  const row = element('li', 'list-group-item d-flex gap-2');
  const body = element('div', 'flex-grow-1 text-break');
  const state = element('div', 'small', say('MANY_WAITING'));
  const icon = element('span', 'dta-state');
  icon.setAttribute('aria-hidden', 'true');
  icon.append(element('span', ''));
  body.append(element('strong', '', file.name), state);
  row.append(icon, body);
  list.append(row);
  mark(row, 'waiting');

  return { row, body, state };
};

const link = (address, text) => Object.assign(element('a', 'me-3', text), { href: address, target: '_blank', rel: 'noopener' });

const send = async (form, file, state) => {
  const data = new FormData(form);
  let content = file;

  if (await isPdf(file)) {
    try {
      content = await readPdf(file, state);
    } catch (error) {
      console.error(error);
      throw new Error(explain(error));
    }
  } else if (limit && file.size > limit) {
    throw new Error(say('ERROR_UPLOAD_SIZE'));
  }

  state.textContent = say('INSERT_BUSY');
  data.set('jform[document]', content, file.name);
  data.set('task', 'import.batch');
  let reply;

  try {
    reply = await (await fetch(form.action + (form.action.includes('?') ? '&' : '?') + 'format=json', { method: 'POST', body: data })).json();
  } catch (error) {
    console.error(error);
    throw new Error(say('INSERT_FAILED'));
  }

  if (!reply.success) {
    throw new Error(reply.message);
  }

  return reply.data;
};

const show = ({ row, state }, { title, edit, repair, warnings }) => {
  mark(row, 'done');
  state.replaceChildren(edit ? link(edit, title) : title);

  if (repair) {
    state.append(link(repair, say('MANY_CHECK')));
  }

  // The server has made these safe to show as HTML, just like the messages of Joomla.
  warnings.forEach(warning => state.append(Object.assign(element('div', 'mt-1'), { innerHTML: warning })));
};

const stay = event => event.preventDefault();

export const convertAll = async (form, field, status) => {
  const files = [...field.files].sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }));
  let stopped = false;
  let made = 0;
  let failed = 0;

  list.replaceChildren();
  list.hidden = false;
  stop.hidden = false;
  stop.disabled = false;
  stop.onclick = () => {
    stopped = true;
    stop.disabled = true;
    status.textContent = say('MANY_STOPPING');
  };
  status.hidden = false;
  window.addEventListener('beforeunload', stay);
  const rows = files.map(addRow);
  progress.max = files.length;
  progress.value = 0;
  progress.hidden = false;

  for (const [index, file] of files.entries()) {
    if (stopped) {
      break;
    }

    status.textContent = say('MANY_BUSY', index + 1, files.length);

    mark(rows[index].row, 'busy');

    try {
      show(rows[index], await send(form, file, rows[index].state));
      made++;
    } catch (error) {
      mark(rows[index].row, 'failed');
      rows[index].state.innerHTML = error.message;
      failed++;
    }

    progress.value = index + 1;
  }

  rows.slice(made + failed).forEach(({ state }) => { state.textContent = say('MANY_LEFT'); });
  window.removeEventListener('beforeunload', stay);
  stop.hidden = true;
  progress.hidden = true;
  // So that the same documents are not converted again by accident.
  field.value = '';
  showFiles(field);
  status.textContent = say('MANY_MADE', made, files.length) + ' ' + say(made === files.length ? 'MANY_DONE' : 'MANY_FAILED');
};
