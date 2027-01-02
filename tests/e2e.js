// Usage: node e2e.js <base url> <screenshot dir> <folder with documents>
// Needs a test site with admin and carl (Manager), both with password Testpass12345!, and no articles.
const { chromium } = require('playwright');
const [base, shots, docs] = process.argv.slice(2);
let failed = 0;
const ok = (name, cond, extra = '') => { if (!cond) failed++; console.log(`${cond ? 'ok  ' : 'FAIL'} ${name} ${cond ? '' : extra}`); };
(async () => {
  const browser = await chromium.launch();
  const errors = [];
  const login = async (user, scale = 2) => {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: scale })).newPage();
    page.setDefaultTimeout(20000);
    page.on('response', r => { if (r.status() >= 500) errors.push(r.status() + ' ' + r.url()); });
    await page.goto(base + '/administrator/');
    await page.fill('#mod-login-username', user);
    await page.fill('#mod-login-password', 'Testpass12345!');
    await page.click('#btn-login-submit');
    await page.waitForSelector('#sidebarmenu');
    return page;
  };
  const open = page => page.goto(base + '/administrator/index.php?option=com_documenttoarticle&view=import');
  const send = async (page, file, title = '') => {
    await open(page);
    await page.setInputFiles('#jform_document', file.name ? file : docs + '/' + file);
    await page.selectOption('#jform_catid', '2');
    await page.fill('#jform_title', title);
    await page.click('main button[type=submit]');
    await page.waitForLoadState('load');
  };
  const message = page => page.textContent('#system-message-container');
  const text = page => page.inputValue('#jform_articletext');

  const admin = await login('admin');
  await open(admin);
  await admin.screenshot({ path: shots + '/form.png' });

  for (const [file, title] of [['pandoc.docx', ''], ['lo/pandoc.docx', ''], ['lo/pandoc.odt', 'Eigen titel <b>x</b>']]) {
    await send(admin, file, title);
    ok(file + ' opens the article', admin.url().includes('option=com_content') && admin.url().includes('layout=edit'), admin.url() + await message(admin));
    ok(file + ' title', (await admin.inputValue('#jform_title')).startsWith(title ? 'Eigen titel x' : 'Zomerfeest van de vereniging'), await admin.inputValue('#jform_title'));
    ok(file + ' unpublished', await admin.inputValue('#jform_state') === '0');
    const html = await text(admin);
    ok(file + ' content', ['<strong>belangrijk</strong>', '<h2>Programma</h2>', '<li>Zaklopen</li>', '<th scope="col">Wie</th>', 'href="https://example.org/'].every(part => html.includes(part)) && !html.includes('[[document'), html);
    const images = [...html.matchAll(/src="(images\/documents\/[^"#]+)/g)].map(m => m[1]);
    ok(file + ' two images', images.length === 2, images.join());
    for (const image of images) {
      const response = await admin.request.get(base + '/' + image);
      ok('  ' + image, response.ok() && response.headers()['content-type'].startsWith('image/') && (await response.body()).length < 3e6, response.status());
    }
  }

  // A title of the longest length still has to get a number when it is used again.
  for (const time of ['first', 'second', 'third']) {
    await send(admin, 'pandoc.docx', 'Lang '.repeat(51));
    ok('longest title, ' + time + ' time', admin.url().includes('layout=edit') && (await admin.inputValue('#jform_title')).length > 235, admin.url() + await message(admin));
  }
  await admin.waitForTimeout(1500);
  await admin.screenshot({ path: shots + '/article.png' });

  for (const [file, expected] of [['lo/pandoc.doc', /\(\.doc\)/], ['foto.jpg', /cannot be converted|niet worden omgezet/], ['sheet/xxe.xlsx', /cannot be read|niet worden gelezen/], ['sheet/herhaal.ods', /table is too large|tabel is te groot/], ['sheet/groot.csv', /table is too large|tabel is te groot/], ['sheet/leden.xls', /old Excel|oud Excel/], ['password.odt', /has a password|heeft een wachtwoord/], ['doctype.docx', /cannot be read|niet worden gelezen/], ['empty.docx', /no text|geen tekst/], ['bomb.docx', /too large|te groot/], ['office/aoo-wachtwoord.odt', /has a password|heeft een wachtwoord/], ['bad/crc.docx', /cannot be read|niet worden gelezen/], ['bad/half.docx', /cannot be converted|niet worden omgezet/], ['bad/xxe.odt', /cannot be read|niet worden gelezen/], ['bad/xxe16.docx', /cannot be read|niet worden gelezen/], ['bad/laughs.odt', /cannot be read|niet worden gelezen/], ['bad/tablebomb.odt', /too long|te lang/], ['bad/many.docx', /too long|te lang/]]) {
    await send(admin, file);
    ok(file + ' refused', admin.url().includes('com_documenttoarticle') && expected.test(await message(admin)), await message(admin));
  }

  await send(admin, 'evil.docx');
  const evil = await text(admin);
  ok('no script or strange link', !/<script|javascript:|onerror=/i.test(evil) && evil.includes('&lt;script&gt;'), evil);

  // Documents that OpenOffice and LibreOffice wrote themselves. Macros are left out, and the user is told so.
  for (const [file, macros] of [['office/aoo.odt', false], ['office/lo.odt', false], ['office/aoo-macro.odt', true], ['office/lo-macro.odt', true], ['bad/macro.docm', true], ['bad/activex.docx', true]]) {
    await send(admin, file);
    ok(file + ' opens the article', admin.url().includes('layout=edit'), await message(admin));
    ok(file + ' message about macros: ' + macros, /contains macros|bevat macro/.test(await message(admin)) === macros, await message(admin));
    if (file === 'office/aoo-macro.odt') await admin.screenshot({ path: shots + '/macro.png' });
    if (file.startsWith('office')) {
      const html = await text(admin);
      ok(file + ' content', ['<strong>zaterdag</strong>', '<h3>Programma</h3>', '<li>Koffie</li>', 'Tomaat', 'href="https://example.org/markt?a=1&amp;b=2"'].every(part => html.includes(part)) && !/Shell|GEHEIM|OPMERKING|KOPTEKST|javascript:/.test(html), html);
    }
  }

  await send(admin, 'bad/html.docx');
  ok('warns about plugin tags', /curly brackets|accolades/.test(await message(admin)), await message(admin));
  await send(admin, 'bad/links.docx');
  ok('only safe links', (await text(admin)).match(/<a /g).length === 1, await text(admin));
  await send(admin, 'bad/math.docx');
  ok('formulas are kept as text', (await text(admin)).includes('b<sup>2</sup>-4ac'), await text(admin));
  await send(admin, 'bad/polyglot.odt');
  const image = (await text(admin)).match(/src="([^"#]+\.png)/);
  ok('nothing hidden in the image', image && !(await (await admin.request.get(base + '/' + image[1])).body()).includes('<?php'), await text(admin));

  // Markdown: images on the web stay linked, images on the computer of the writer get a marked place.
  await send(admin, 'md/rijk.md');
  ok('markdown opens the repair screen', admin.url().includes('view=repair'), admin.url());
  const repair = admin.url();
  const rows = () => admin.$$eval('main tbody tr', all => all.map(row => row.innerText));
  ok('repair screen lists the images', (await rows()).some(row => /plan tuin\.png/.test(row)) && (await rows()).some(row => /example\.org/.test(row)), await rows());
  await admin.waitForFunction(() => [...document.querySelectorAll('[data-status]')].every(status => status.textContent !== ''));
  ok('images that do not load are reported', /does not load|laadt niet/.test((await rows()).join()), await rows());
  await admin.evaluate(() => scrollTo(0, 0));
  await admin.screenshot({ path: shots + '/repair.png', fullPage: true });
  await admin.click('main a.btn-outline-primary');
  await admin.waitForSelector('#jform_title');
  const markdown = await text(admin);
  ok('markdown opens the article', await admin.inputValue('#jform_title') === 'Handleiding voor de moestuin', admin.url());
  ok('markdown content', ['<h2>Stappen</h2>', '<ol start="3">', '<pre><code>', 'href="https://example.org/?a=1&amp;b=2"', '<img src="https://example.org/foto.jpg" alt="Foto"', 'data-document-image="', 'plan tuin.png'].every(part => markdown.includes(part)), markdown);
  ok('markdown has nothing dangerous', !/<script|javascript:|onclick|<img[^>]*onerror|\[\[document/i.test(markdown), markdown);

  // Repair: files find their place by name, or are chosen for one image.
  const png = (await admin.evaluate(() => { const c = document.createElement('canvas'); c.width = 40; c.height = 20; c.getContext('2d').fillRect(0, 0, 40, 20); return c.toDataURL('image/png').split(',')[1]; }));
  const file = (name, buffer = Buffer.from(png, 'base64')) => ({ name, mimeType: 'image/png', buffer });
  const place = async () => { await admin.click('main button[type=submit]'); await admin.waitForLoadState('load'); };
  const total = (await admin.goto(repair), await rows()).length;
  await admin.setInputFiles('#files', [file('PLAN tuin.png'), file('onbekend<b>.png')]);
  await place();
  ok('image placed by name', (await rows()).length === total - 1 && !/plan tuin/.test((await rows()).join()), await rows());
  ok('unknown name reported', /onbekend/.test(await message(admin)) && !(await admin.$('#system-message-container b')), await message(admin));
  await admin.locator('main tbody tr', { hasText: 'example.org' }).first().locator('input').setInputFiles(file('x.png', Buffer.from('<?php echo 1;')));
  await place();
  ok('other file refused', /not placed|niet geplaatst/.test(await message(admin)) && (await rows()).length === total - 1, await message(admin));
  await admin.locator('main tbody tr', { hasText: 'example.org' }).first().locator('input').setInputFiles(file('anders.png'));
  await place();
  ok('remote image replaced', (await rows()).length === total - 2, await rows());
  await place();
  ok('nothing chosen', /not chosen an image|nog geen afbeelding/.test(await message(admin)), await message(admin));
  await admin.goto(base + '/administrator/index.php?option=com_documenttoarticle');
  ok('dashboard shows unfinished articles', await admin.locator('#document-unfinished a', { hasText: 'Handleiding voor de moestuin' }).count() === 1);
  await admin.goto(base + '/administrator/index.php?option=com_content&task=article.edit&id=' + repair.match(/id=(\d+)/)[1]);
  await admin.waitForSelector('#jform_title');
  const repaired = await text(admin);
  const placed = [...repaired.matchAll(/<img src="(images\/documents\/[^"#]+)[^>]*alt="([^"]*)"/g)];
  ok('repaired text', placed.length >= 2 && placed.some(m => m[2] === 'Foto') && ['<h2>Stappen</h2>', '<ol start="3">', '<pre><code>'].every(part => repaired.includes(part)), repaired);
  for (const m of placed) ok('  ' + m[1], (await admin.request.get(base + '/' + m[1])).ok());
  await admin.waitForTimeout(1500);
  await admin.screenshot({ path: shots + '/markdown.png' });
  const forged = await admin.request.post(repair, { form: { task: 'repair.save', id: repair.match(/id=(\d+)/)[1] } });
  ok('repair needs a token', !/not chosen an image|nog geen afbeelding/.test(await forged.text()));

  // The four quarters of the picture are red, green, blue and white; only green may be left.
  for (const file of ['crop/crop.docx', 'crop/crop.odt']) {
    await send(admin, file);
    const source = (await text(admin)).match(/src="([^"#]+)/)[1];
    const size = await admin.evaluate(async address => {
      const image = new Image(); image.src = address; await image.decode();
      const c = document.createElement('canvas'); c.width = image.width; c.height = image.height;
      const context = c.getContext('2d'); context.drawImage(image, 0, 0);
      return [image.width, image.height, ...context.getImageData(1, 1, 1, 1).data, ...context.getImageData(c.width - 2, c.height - 2, 1, 1).data].join();
    }, base + '/' + source);
    ok(file + ' is cut', size === '100,50,0,255,0,255,0,255,0,255', size);
  }

  await send(admin, { name: 'latin.md', mimeType: 'text/plain', buffer: Buffer.from('# Caf\xe9\n\nVoil\xe0 <img src="<b>x</b>">', 'latin1') });
  ok('strange name of an image is only text', !(await admin.$('main tbody th b')), admin.url());
  await admin.click('main a.btn-outline-primary');
  await admin.waitForSelector('#jform_title');
  ok('other encoding', await admin.inputValue('#jform_title') === 'Café' && (await text(admin)).includes('Voilà'), await text(admin));
  await send(admin, { name: 'photo.md', mimeType: 'text/plain', buffer: Buffer.from([0x89, 0x50, 0x4e, 0x47, 0, 1, 2, 0]) });
  ok('other file with the name .md refused', /cannot be converted|niet worden omgezet/.test(await message(admin)), await message(admin));
  await send(admin, 'md/lt.md');
  ok('endless markdown refused', /too long|te lang/.test(await message(admin)), await message(admin));

  // A title and headings that are only larger letters.
  for (const file of ['stijl/letters.docx', 'stijl/letters.odt']) {
    await send(admin, file);
    const html = await text(admin);
    ok(file + ' title and headings', (await admin.inputValue('#jform_title')).startsWith('Nieuwsbrief voorjaar') && (html.match(/<h2>/g) || []).length === 2 && html.includes('<strong>Let op:</strong>') && html.includes('<img'), html);
  }

  // Plain text and web pages.
  const plain = (name, source, encoding = 'utf8') => ({ name, mimeType: '', buffer: Buffer.from(source, encoding) });
  await send(admin, plain('brief.txt', 'NIEUWSBRIEF CAF\xc9\r\n\r\nBeste leden, <script>alert(1)</script>\r\n\r\nProgramma\r\n---------\r\n1. Koffie\r\n2. Taart\r\n   - appel\r\n\r\nWat\tPrijs\r\nBier\t2,50\r\n\r\nZie https://example.org/a?b=1&c=2.\r\n', 'latin1'));
  const brief = await text(admin);
  ok('text opens the article', admin.url().includes('layout=edit') && await admin.inputValue('#jform_title') === 'NIEUWSBRIEF CAFÉ', admin.url() + await message(admin));
  ok('text content', ['&lt;script&gt;', '<h2>Programma</h2>', '<li>appel</li>', '<td>2,50</td>', '<a href="https://example.org/a?b=1&amp;c=2">'].every(part => brief.includes(part)) && !/<script/.test(brief), brief);
  // Web pages only when an administrator allows them.
  await send(admin, plain('pagina.html', '<p>tekst</p>'));
  ok('web page refused', /switched off|staan uit/.test(await message(admin)), admin.url() + await message(admin));
  ok('web page not offered', !(await admin.getAttribute('#jform_document', 'accept')).includes('html'));
  const allowPages = async allow => {
    await admin.goto(base + '/administrator/index.php?option=com_config&view=component&component=com_documenttoarticle');
    await admin.check('#jform_allow_html' + (allow ? 1 : 0), { force: true });
    await admin.evaluate(() => Joomla.submitbutton('component.apply'));
    await admin.waitForSelector('#system-message-container .alert-success, #system-message-container joomla-alert');
  };
  await allowPages(true);
  await admin.screenshot({ path: shots + '/options.png' });
  await open(admin);
  ok('web page offered', (await admin.getAttribute('#jform_document', 'accept')).includes('.html'));
  await send(admin, plain('pagina.HTM', '<html><head><title>Feest - Site</title><style>.v{font-weight:700}</style></head><body><nav>Menu</nav><h1>Feest</h1><script>alert(1)</script><p class=v onclick="x()">Welkom</p><p hidden>geheim</p><a href="javascript:alert(1)">klik</a><table><tr><td><table><tr><td>links</td></tr></table></td><td>rechts</td></tr></table><img src="pagina_files/zaal%20groot.png" alt="Zaal" onerror="alert(1)"></body></html>'));
  ok('web page opens the repair screen', admin.url().includes('view=repair') && (await rows()).length === 1, admin.url() + await message(admin));
  await admin.setInputFiles('#files', [file('zaal groot.png')]);
  await place();
  await admin.goto(base + '/administrator/index.php?option=com_content&task=article.edit&id=' + admin.url().match(/id=(\d+)/)[1]);
  await admin.waitForSelector('#jform_title');
  const page1 = await text(admin);
  ok('web page content', await admin.inputValue('#jform_title') === 'Feest' && page1.includes('<strong>Welkom</strong>') && page1.includes('rechts') && /<img src="images\/documents\/[^>]*alt="Zaal"/.test(page1), page1);
  ok('nothing else of the web page', !/script|onclick|onerror|geheim|Menu|<table|class=/.test(page1), page1);
  await send(admin, { name: 'foto.txt', mimeType: '', buffer: Buffer.from([0x89, 0x50, 0x4e, 0x47, 0, 1, 2, 0]) });
  ok('other file with the name .txt refused', /cannot be converted|niet worden omgezet/.test(await message(admin)), await message(admin));
  await send(admin, plain('leeg.html', '<title>x</title><script>document.write("tekst")</script>'));
  ok('web page without text refused', /no text|geen tekst/.test(await message(admin)), await message(admin));
  await allowPages(false);
  await send(admin, plain('pagina.html', '<p>tekst</p>'));
  ok('web page refused again', /switched off|staan uit/.test(await message(admin)), await message(admin));

  // PDF: read by the browser, which sends the content and not the PDF.
  const pdf = async file => {
    await open(admin);
    await admin.setInputFiles('#jform_document', docs + '/' + file);
    await admin.selectOption('#jform_catid', '2');
    await admin.click('main button[type=submit]');
    await admin.waitForFunction(() => document.querySelector('#jform_articletext, main tbody') || document.querySelector('joomla-alert'), null, { timeout: 60000 });
    await admin.waitForLoadState('load');
  };
  await pdf('pdf/own/pandoc.pdf');
  ok('pdf opens the article', admin.url().includes('layout=edit') && (await admin.inputValue('#jform_title')).startsWith('Zomerfeest van de vereniging'), await message(admin));
  const read = await text(admin);
  ok('pdf content', ['<strong>belangrijk</strong>', '<h2>Programma</h2>', '<li>Zaklopen</li>', '<td>Gast</td>', 'href="https://example.org/', '<li>Mail naar het bestuur.</li>'].every(part => read.includes(part)), read);
  const drawn = [...read.matchAll(/src="(images\/documents\/[^"#]+)/g)].map(m => m[1]);
  ok('pdf has two images', drawn.length === 2 && (await Promise.all(drawn.map(async one => (await admin.request.get(base + '/' + one)).ok()))).every(Boolean), drawn.join());
  await admin.waitForTimeout(1500);
  await admin.screenshot({ path: shots + '/pdf.png' });
  await pdf('pdf/own/ramrod1.pdf');
  ok('pdf tells which pages are pictures', /16, 17, 18, 19, 20/.test(await message(admin)), await message(admin));
  for (const [file, expected] of [['pdf/scan.pdf', /probably is a scan|waarschijnlijk is het een scan/], ['pdf/password.pdf', /has a password|heeft een wachtwoord/], ['pdf/broken.pdf', /cannot be read|niet worden gelezen/]]) {
    await pdf(file);
    ok(file + ' refused', admin.url().includes('com_documenttoarticle') && expected.test(await message(admin)), await message(admin));
    ok(file + ' can choose another file', await admin.isEnabled('main button[type=submit]'));
  }
  // What the browser sends can be forged.
  await send(admin, 'pdf/forged.docx');
  ok('forged images are missing', admin.url().includes('view=repair'), await message(admin));
  await admin.click('main a.btn-outline-primary');
  await admin.waitForSelector('#jform_title');
  const forged2 = await text(admin);
  ok('nothing strange from a forged file', !/<script|<img[^>]*onerror|javascript:|etc\/passwd"|<iframe/i.test(forged2) && forged2.includes('&lt;script&gt;'), forged2);

  // Spreadsheets become tables.
  for (const file of ['sheet/leden.xlsx', 'sheet/leden.ods']) {
    await send(admin, file);
    const html = await text(admin);
    ok(file + ' content', (await admin.inputValue('#jform_title')).startsWith('leden') && ['<h2>Contributie</h2>', '<th scope="col">Bedrag</th>', '25%', 'Anna &lt;script&gt;', 'colspan="2"', '<h2>Bestuur</h2>'].every(part => html.includes(part)) && /1[.,]274[.,]50/.test(html) && !html.includes('GEHEIM'), html);
  }
  await send(admin, 'sheet/leden.csv');
  ok('csv content', (html => ['<td>Café &lt;b&gt;x&lt;/b&gt;</td>', 'Bob; de Boer', '12,50'].every(part => html.includes(part)))(await text(admin)), await text(admin));

  // The button below the editor puts a document where the cursor is.
  await admin.goto(base + '/administrator/index.php?option=com_content&task=article.add');
  await admin.waitForFunction(() => window.tinymce?.get('jform_articletext')?.initialized);
  await admin.fill('#jform_title', 'Bestaand artikel');
  const content = () => admin.evaluate(() => Joomla.editors.instances.jform_articletext.getValue());
  await admin.evaluate(() => {
    const editor = tinymce.get('jform_articletext');
    editor.setContent('<p>Begin</p><p>HIER</p><p>Eind</p>');
    editor.selection.select(editor.dom.select('p')[1].firstChild);
    editor.focus();
  });
  const insert = async (file, wait = true) => {
    const button = admin.locator('.tox-toolbar__primary button, .tox-toolbar button, .editor-xtd-buttons button', { hasText: /CMS Content|CMS inhoud/ }).first();
    if (await button.count()) await button.click();
    await admin.locator('.tox-collection__item, .editor-xtd-buttons button', { hasText: /Insert document|Document invoegen/ }).first().click();
    const frame = admin.frameLocator('joomla-dialog iframe, .joomla-modal.show iframe');
    await frame.locator('main button[type=submit]:enabled, button[type=submit]:enabled').first().waitFor();
    await frame.locator('#jform_document').setInputFiles(docs + '/' + file);
    if (file === 'sheet/leden.xlsx') await admin.screenshot({ path: shots + '/insert.png' });
    await frame.locator('button[type=submit]').first().click();
    if (wait) await admin.waitForSelector('joomla-dialog', { state: 'detached', timeout: 60000 });
    return frame;
  };
  await insert('sheet/leden.xlsx');
  let inserted = await content();
  ok('table where the cursor was', /Begin[\s\S]*<h2>Contributie[\s\S]*Totaal[\s\S]*Eind/.test(inserted) && !inserted.includes('HIER') && inserted.indexOf('Begin') < inserted.indexOf('<table'), inserted);
  ok('told that it is inserted', /Save the article|Sla het artikel op/.test(await message(admin)), await message(admin));
  await admin.screenshot({ path: shots + '/inserted.png' });
  const end = () => admin.evaluate(() => { const editor = tinymce.get('jform_articletext'); editor.selection.select(editor.getBody(), true); editor.selection.collapse(false); editor.focus(); });
  await end();
  await insert('pandoc.docx');
  await end();
  await insert('pdf/own/pandoc.pdf');
  await end();
  await insert('md/rijk.md');
  inserted = await content();
  ok('word, pdf and markdown inserted', (inserted.match(/Zomerfeest van de vereniging/g) || []).length === 2 && (inserted.match(/src="images\/documents\//g) || []).length >= 4 && inserted.includes('<h2>Handleiding voor de ') && inserted.includes('data-document-image'), inserted);
  ok('told about missing images', /plan tuin/.test(await message(admin)) && /DocumentToArticle/.test(await message(admin)), await message(admin));
  ok('nothing dangerous inserted', !/<script|javascript:|onclick|<img[^>]*onerror|\[\[document/i.test(inserted), inserted);
  const window1 = await insert('sheet/groot.csv', false);
  await window1.locator('joomla-alert').waitFor();
  ok('error stays in the window', /table is too large|tabel is te groot/.test(await window1.locator('#system-message-container').textContent()) && await content() === inserted);
  await window1.locator('#jform_document').setInputFiles(docs + '/pdf/scan.pdf');
  await window1.locator('button[type=submit]').first().click();
  await window1.locator('joomla-alert', { hasText: /scan/ }).waitFor();
  ok('scan refused in the window', await content() === inserted);
  await admin.keyboard.press('Escape');
  await admin.locator('joomla-dialog .button-close, joomla-dialog button').first().click({ timeout: 2000 }).catch(() => {});
  await admin.selectOption('#jform_catid', '2').catch(() => {});
  await admin.evaluate(() => { document.querySelector('#jform_catid').value = '2'; Joomla.submitbutton('article.apply'); });
  await admin.waitForURL(/id=\d+/);
  await admin.waitForSelector('#jform_title');
  ok('saved with everything in it', (html => ['Begin', 'Contributie', 'Zomerfeest', 'moestuin', 'data-document-image'].every(part => html.includes(part)))(await text(admin)), await content());
  const again = admin.url().match(/id=(\d+)/)[1];
  await admin.goto(base + '/administrator/index.php?option=com_documenttoarticle&view=repair&id=' + again);
  ok('missing images can be added after saving', (await rows()).some(row => /plan tuin/.test(row)), await rows());
  const naked = await admin.request.post(base + '/administrator/index.php?option=com_documenttoarticle&format=json', { form: { task: 'import.insert' } });
  ok('insert needs a token', (await naked.json()).success === false && !/Choose a document|Kies eerst/.test(await naked.text()), await naked.text());

  const carl = await login('carl', 1);
  await open(carl);
  ok('manager without permission is refused', !(await carl.$('#jform_document')));
  await carl.goto(base + '/administrator/index.php?option=com_content&task=article.add');
  await carl.waitForFunction(() => window.tinymce?.get('jform_articletext')?.initialized);
  ok('no button without permission', !(await carl.content()).includes('layout=insert'));

  // Without a token nothing may happen.
  const reply = await admin.request.post(base + '/administrator/index.php?option=com_documenttoarticle', { form: { task: 'import.import', 'jform[catid]': '2' } });
  ok('token needed', !/Choose a document first|Kies eerst een document/.test(await reply.text()));

  ok('no server errors', errors.length === 0, errors.join('\n'));
  console.log(failed ? `${failed} failed` : 'all passed');
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
