/**
 * Turns a file field into an area to drop files on. The field itself covers the area, so that the browser, the keyboard
 * and a screen reader keep treating it as an ordinary file field.
 *
 * @copyright  (C) 2026 Koelmanlabs
 * @license    GNU General Public License version 3 or later
 */

const most = 6;

/** Shows which files are chosen. Call this after a script changed the field. */
export const showFiles = field => {
  const area = field.closest('[data-drop]');
  const list = area.querySelector('ul');
  const names = [...field.files].map(file => file.name);
  const shown = names.length > most ? [...names.slice(0, most - 1), `+ ${names.length - most + 1}`] : names;
  list.replaceChildren(...shown.map(name => Object.assign(document.createElement('li'), { textContent: name })));
  area.classList.toggle('has-files', names.length > 0);
  area.querySelector('[data-drop-hint]').hidden = names.length > 0;
};

document.querySelectorAll('[data-drop]').forEach(area => {
  const field = area.querySelector('input[type=file]');
  const over = on => () => area.classList.toggle('is-over', on);
  field.addEventListener('dragenter', over(true));
  ['dragleave', 'dragend', 'drop'].forEach(name => field.addEventListener(name, over(false)));
  field.addEventListener('change', () => showFiles(field));
  area.classList.add('is-ready');
  showFiles(field);
});

// The browser can restore the field when somebody comes back to the page.
window.addEventListener('pageshow', () => document.querySelectorAll('[data-drop] input[type=file]').forEach(showFiles));
