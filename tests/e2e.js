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
  const open = page => page.goto(base + '/administrator/index.php?option=com_documenttoarticle');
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
  await admin.waitForTimeout(1500);
  await admin.screenshot({ path: shots + '/article.png' });

  for (const [file, expected] of [['lo/pandoc.doc', /\(\.doc\)/], ['foto.jpg', /not a text document|geen tekstdocument/], ['sheet.xlsx', /not a text document|geen tekstdocument/], ['password.odt', /has a password|heeft een wachtwoord/], ['doctype.docx', /cannot be read|niet worden gelezen/], ['empty.docx', /no text|geen tekst/], ['bomb.docx', /too large|te groot/], ['office/aoo-wachtwoord.odt', /has a password|heeft een wachtwoord/], ['bad/crc.docx', /cannot be read|niet worden gelezen/], ['bad/half.docx', /not a text document|geen tekstdocument/], ['bad/xxe.odt', /cannot be read|niet worden gelezen/], ['bad/xxe16.docx', /cannot be read|niet worden gelezen/], ['bad/laughs.odt', /cannot be read|niet worden gelezen/], ['bad/tablebomb.odt', /too long|te lang/], ['bad/many.docx', /too long|te lang/]]) {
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
  await admin.click('main a.btn-secondary');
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
  await open(admin);
  ok('import screen shows unfinished articles', await admin.locator('main a', { hasText: 'Handleiding voor de moestuin' }).count() === 1);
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
  await admin.click('main a.btn-secondary');
  await admin.waitForSelector('#jform_title');
  ok('other encoding', await admin.inputValue('#jform_title') === 'Café' && (await text(admin)).includes('Voilà'), await text(admin));
  await send(admin, { name: 'photo.md', mimeType: 'text/plain', buffer: Buffer.from([0x89, 0x50, 0x4e, 0x47, 0, 1, 2, 0]) });
  ok('other file with the name .md refused', /not a text document|geen tekstdocument/.test(await message(admin)), await message(admin));
  await send(admin, 'md/lt.md');
  ok('endless markdown refused', /too long|te lang/.test(await message(admin)), await message(admin));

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
  await admin.click('main a.btn-secondary');
  await admin.waitForSelector('#jform_title');
  const forged2 = await text(admin);
  ok('nothing strange from a forged file', !/<script|<img[^>]*onerror|javascript:|etc\/passwd"|<iframe/i.test(forged2) && forged2.includes('&lt;script&gt;'), forged2);

  const carl = await login('carl', 1);
  await open(carl);
  ok('manager without permission is refused', !(await carl.$('#jform_document')));

  // Without a token nothing may happen.
  const reply = await admin.request.post(base + '/administrator/index.php?option=com_documenttoarticle', { form: { task: 'import.import', 'jform[catid]': '2' } });
  ok('token needed', !/Choose a document first|Kies eerst een document/.test(await reply.text()));

  ok('no server errors', errors.length === 0, errors.join('\n'));
  console.log(failed ? `${failed} failed` : 'all passed');
  await browser.close();
})().catch(e => { console.error(e); process.exit(1); });
