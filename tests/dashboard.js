// Usage: node dashboard.js <base url> <screenshot dir> <documents dir>
// Tests the dashboard, the options and adding a document to an existing article. Needs the user admin with
// password Testpass12345!, no articles and the usual options.
const { chromium } = require('playwright');
const [base, shots, docs] = process.argv.slice(2);
let failed = 0;
const ok = (name, good, extra = '') => { if (!good) failed++; console.log((good ? '[OK] ' : '[FAIL] ') + name + (good ? '' : ' ' + String(extra).slice(0, 700))); };

(async () => {
  const browser = await chromium.launch();
  const login = async name => {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 1000 } })).newPage();
    page.setDefaultTimeout(15000);
    await page.goto(base + '/administrator/');
    await page.fill('#mod-login-username', name);
    await page.fill('#mod-login-password', 'Testpass12345!');
    await page.click('#btn-login-submit');
    await page.waitForSelector('#sidebarmenu');
    return page;
  };
  const component = base + '/administrator/index.php?option=com_documenttoarticle';
  const admin = await login('admin');
  const errors = [];
  admin.on('pageerror', error => errors.push(admin.url() + ' ' + error.stack));
  const message = async () => admin.textContent('#system-message-container');
  const text = async () => admin.inputValue('#jform_articletext');
  const plain = (name, source) => ({ name, mimeType: '', buffer: Buffer.from(source) });
  const options = async values => {
    await admin.goto(base + '/administrator/index.php?option=com_config&view=component&component=com_documenttoarticle');
    await admin.evaluate(list => {
      for (const [name, value] of Object.entries(list)) {
        const radio = document.querySelector(`input[name="jform[${name}]"][value="${value}"]`);
        if (radio && radio.type === 'radio') radio.checked = true; else document.querySelector(`[name="jform[${name}]"]`).value = value;
      }
      Joomla.submitbutton('component.apply');
    }, values);
    await admin.waitForSelector('#system-message-container joomla-alert');
    await admin.waitForTimeout(700);
  };
  const make = async (file, category = '2') => {
    await admin.goto(component + '&view=import&target=new');
    await admin.setInputFiles('#jform_document', file.name ? file : docs + '/' + file);
    if (category) await admin.selectOption('#jform_catid', category);
    await admin.click('main button[type=submit]');
    await admin.waitForLoadState('load');
  };
  const choose = async (id, file, position) => {
    await admin.goto(component);
    await admin.click('#document-start a[href*=existing]');
    await admin.waitForSelector('#jform_target1:checked', { state: 'attached' });
    await admin.setInputFiles('#jform_document', file);
    if (id) await admin.evaluate(value => { document.querySelector('#jform_article_id').value = value; }, id);
    if (position === 'start') await admin.click('label[for=jform_position1]');
    await admin.click('main button[type=submit]');
    await admin.waitForLoadState('load');
  };

  await admin.goto(component);
  ok('dashboard is the first screen', await admin.locator('#document-start a').count() === 3);
  ok('empty list', /Nothing here yet|nog niets/.test(await admin.textContent('#document-recent')));
  ok('checks', await admin.locator('#document-checks li').count() === 6, await admin.textContent('#document-checks'));
  ok('texts', !/COM_DOCUMENTTOARTICLE/.test(await admin.textContent('body')));
  ok('icon', await admin.evaluate(() => document.querySelector('#document-start img').naturalWidth > 0));

  await make(plain('intro.md', '# Kamp\n\nEerste alinea.\n\n| a | b |\n|---|---|\n| 1 | 2 |\n\nTweede alinea.\n\nDerde alinea.'));
  const before = await text();
  ok('usual article', !before.includes('system-readmore') && before.includes('<table class="table">'), before);
  const id = new URL(admin.url()).searchParams.get('id') || await admin.inputValue('#jform_id');

  // Everything of the article has to be the same as when Joomla itself opens it, apart from the text.
  await admin.fill('#jform_metadesc', 'Omschrijving', { force: true });
  await admin.evaluate(() => { document.querySelector('#jform_attribs_show_title').value = '0'; document.querySelector('#jform_images_image_intro_alt').value = 'Alt'; });
  await admin.evaluate(() => Joomla.submitbutton('article.apply'));
  await admin.waitForSelector('#system-message-container joomla-alert');
  const values = () => admin.evaluate(() => Object.fromEntries([...new FormData(document.getElementById('item-form'))].filter(([name]) => name.startsWith('jform[')).filter(([name]) => !/articletext/.test(name))));
  await admin.goto(base + '/administrator/index.php?option=com_content&task=article.edit&id=' + id);
  await admin.waitForSelector('#jform_title');
  const original = await values();
  const saved = await text();

  await choose('', plain('a.txt', 'Erbij'));
  ok('no article chosen', /Choose the article|Kies het artikel/.test(await message()) && await admin.isChecked('#jform_target1'), await message());
  ok('category hidden', !await admin.isVisible('#jform_title'));
  await admin.screenshot({ path: shots + '/existing.png', fullPage: true });
  await choose('999999', plain('a.txt', 'Erbij'));
  ok('unknown article', /not permitted|niet toegestaan/i.test(await message()), await message());

  await choose(id, docs + '/pandoc.docx');
  ok('article opens', admin.url().includes('option=com_content') && await admin.inputValue('#jform_title') === original['jform[title]'], admin.url() + await message());
  ok('told to save', /not saved yet|nog niet opgeslagen/.test(await message()), await message());
  const added = await text();
  ok('added at the end', added.startsWith(saved.slice(0, 60)) && added.indexOf('Programma') > added.indexOf('Derde alinea') && /<img src="images\/documents/.test(added), added);
  const now = await values();
  ok('rest of the article is the same', JSON.stringify(now) === JSON.stringify(original), Object.keys({ ...now, ...original }).filter(key => now[key] !== original[key]).map(key => `${key}: ${original[key]} > ${now[key]}`).join('; '));
  await admin.waitForTimeout(1200);
  await admin.screenshot({ path: shots + '/added.png' });
  await admin.evaluate(() => Joomla.submitbutton('article.cancel'));
  await admin.waitForURL(/view=articles/);
  await admin.goto(base + '/administrator/index.php?option=com_content&task=article.edit&id=' + id);
  await admin.waitForSelector('#jform_title');
  ok('close leaves the article as it was', await text() === saved, await text());
  await choose(id, plain('boven.txt', 'Nieuw bovenaan'), 'start');
  await admin.evaluate(() => Joomla.submitbutton('article.save'));
  await admin.waitForURL(/view=articles/);
  await admin.goto(base + '/administrator/index.php?option=com_content&task=article.edit&id=' + id);
  await admin.waitForSelector('#jform_title');
  ok('added at the start and saved', /^\s*<p>Nieuw bovenaan<\/p>/.test(await text()) && (await text()).includes('Derde alinea'), await text());
  await admin.evaluate(() => Joomla.submitbutton('article.cancel'));
  await admin.waitForURL(/view=articles/);

  // The window to choose an article.
  await admin.goto(component + '&view=import&target=existing');
  await admin.locator('main .js-modal-content-select-field button, main [data-button-action=select]').first().click();
  const list = admin.frameLocator('joomla-dialog iframe');
  await list.locator('a[data-content-select], a.select-link').first().click();
  await admin.waitForFunction(() => Number(document.querySelector('#jform_article_id').value) > 0);
  ok('choose an article in the window', true);

  // The options.
  await options({ allow_docx: 0, allow_pdf: 0, category: 2, read_more: 2, table_style: 'both', table_scroll: 1 });
  await admin.screenshot({ path: shots + '/options.png', fullPage: true });
  await admin.goto(component + '&view=import&target=new');
  const accept = await admin.getAttribute('#jform_document', 'accept');
  ok('types not offered', !/docx|pdf|html/.test(accept) && /odt/.test(accept), accept);
  ok('category chosen already', await admin.inputValue('#jform_catid') === '2');
  await admin.screenshot({ path: shots + '/import.png', fullPage: true });
  for (const file of ['pandoc.docx', 'pdf/own/pandoc.pdf']) {
    await admin.goto(component + '&view=import&target=new');
    await admin.setInputFiles('#jform_document', docs + '/' + file);
    await admin.click('main button[type=submit]');
    await admin.waitForSelector('#system-message-container joomla-alert');
    ok(file + ' refused', /switched off|staan uit/.test(await message()), await message());
  }
  await make(plain('meer.md', '# Meer\n\nEerste alinea.\n\n| a | b |\n|---|---|\n| 1 | 2 |\n\nTweede alinea.\n\nDerde alinea.'), '');
  const styled = await text();
  ok('read more', /Tweede alinea\.<\/p>\s*<hr id="system-readmore"[^>]*>\s*<p>Derde/.test(styled), styled);
  ok('tables', styled.includes('<div class="table-responsive"><table class="table table-striped table-bordered">'), styled);
  await make(plain('kort.md', '# Kort\n\nEerste alinea.\n\nTweede alinea.'), '');
  ok('no read more at the end', !(await text()).includes('system-readmore'), await text());
  await options({ allow_docx: 1, allow_pdf: 1, category: 0, read_more: 0, table_style: 'plain', table_scroll: 0 });

  await make(plain('foto.md', '# Met foto\n\n![Foto](weg.png)'));
  await admin.goto(component);
  ok('recent articles', await admin.locator('#document-recent tbody tr').count() === 4 && /\.md/.test(await admin.textContent('#document-recent')), await admin.textContent('#document-recent'));
  ok('missing images', /Met foto/.test(await admin.textContent('#document-unfinished')));
  await admin.screenshot({ path: shots + '/dashboard.png', fullPage: true });
  // Several documents at once.
  const rows = () => admin.$$eval('#document-list li', list => list.map(row => ({ done: 'success', failed: 'danger' }[row.dataset.state] || '') + ': ' + row.innerText));
  const files = async (...list) => {
    await admin.goto(component + '&view=import&target=new');
    await admin.selectOption('#jform_catid', '2');
    await admin.setInputFiles('#jform_document', list);
  };
  const { readFileSync } = require('fs');
  const real = name => ({ name: name.replace(/.*\//, ''), mimeType: '', buffer: readFileSync(docs + '/' + name) });
  await files(real('pandoc.docx'), real('pdf/own/pandoc.pdf'), real('empty.docx'), plain('10.md', '# Tien\n\n![a](weg.png)\n\n{loadposition x}'), plain('9.txt', 'Negen'), plain('<img src=x onerror=boem()>.zip', 'geen zip'));
  ok('number of documents is told', /\b6\b/.test(await admin.textContent('#document-status')) && await admin.isDisabled('#jform_title'), await admin.textContent('#document-status'));
  await admin.click('main button[type=submit]');
  await admin.waitForSelector('#document-stop', { state: 'visible' });
  await admin.waitForFunction(() => document.querySelector('#document-stop').hidden, null, { timeout: 60000 });
  const done = await rows();
  ok('four of six', /4 (of|van) 6/.test(await admin.textContent('#document-status')) && done.filter(row => row.startsWith('success')).length === 4 && done.filter(row => row.startsWith('danger')).length === 2, done.join('\n'));
  ok('in order', done.findIndex(row => row.includes('9.txt')) < done.findIndex(row => row.includes('10.md')), done.join('\n'));
  ok('reasons', done.some(row => /empty.docx/.test(row) && /no text|geen tekst/.test(row)) && done.some(row => /onerror/.test(row)) && !await admin.locator('#document-list img').count(), done.join('\n'));
  ok('warnings and repair', await admin.locator('#document-list a[href*="view=repair"]').count() === 1 && done.some(row => /\{/.test(row)), done.join('\n'));
  ok('field is empty again', await admin.evaluate(() => document.querySelector('#jform_document').files.length) === 0 && await admin.isEnabled('main button[type=submit]'));
  await admin.screenshot({ path: shots + '/many.png', fullPage: true });
  const first = await admin.locator('#document-list a').first().getAttribute('href');
  await admin.goto(new URL(first, base).href);
  ok('link opens the article', await admin.locator('#jform_title').count() === 1 && await admin.inputValue('#jform_state') === '0', admin.url());

  await files(...Array.from({ length: 5 }, (_, number) => plain(`deel ${number}.md`, `# Deel ${number}\n\nTekst`)));
  await admin.click('main button[type=submit]');
  await admin.click('#document-stop');
  await admin.waitForFunction(() => document.querySelector('#document-stop').hidden);
  ok('stop', (await rows()).some(row => /Not converted|Niet omgezet/.test(row)) && (await rows())[0].startsWith('success'), (await rows()).join('\n'));

  await files(plain('a.md', 'a'), plain('b.md', 'b'));
  await admin.click('label[for=jform_target1]');
  await admin.click('main button[type=submit]');
  ok('only one in an existing article', /only one document|maar één document|only one document/.test(await message()), await message());
  await choose('', plain('a.md', 'a'));
  ok('one file when adding', !await admin.evaluate(() => document.querySelector('#jform_document').multiple));

  // A new version of a document.
  const png = name => ({ name, mimeType: 'image/png', buffer: readFileSync(docs + '/logo.png') });
  await make(real('pandoc.docx'));
  const report = await admin.inputValue('#jform_id').catch(() => '') || new URL(admin.url()).searchParams.get('id');
  const pictures = html => [...html.matchAll(/src="(images\/documents\/[^"#]+)/g)].map(match => match[1]);
  const oldText = await text();
  const update = async (id, file) => {
    await admin.goto(component + '&view=import&target=update&article=' + id);
    await admin.setInputFiles('#jform_document', file);
    await admin.click('main button[type=submit]');
    await admin.waitForLoadState('load');
  };
  await admin.fill('#jform_title', 'Eigen titel');
  await admin.evaluate(() => Joomla.submitbutton('article.save'));
  await admin.waitForURL(/view=articles/);
  await update(report, real('pandoc.docx'));
  ok('same document gives the same text', (await text()).replace(/\s+/g, '') === oldText.replace(/\s+/g, '') && await admin.inputValue('#jform_title') === 'Eigen titel', await text());
  ok('same images are not stored twice', pictures(await text()).length === 2 && pictures(await text()).join() === pictures(oldText).join(), pictures(await text()).join());
  ok('told that the text is not saved', /not saved yet|nog niet opgeslagen/.test(await message()), await message());
  await admin.evaluate(() => Joomla.submitbutton('article.cancel'));
  await admin.waitForURL(/view=articles/);

  await make(plain('verslag.md', '# Verslag\n\nEen.\n\n![Zaal](zaal.png)\n\nTwee.'));
  const place = admin.url().match(/id=(\d+)/)[1];
  await admin.setInputFiles('#files', png('zaal.png'));
  await admin.locator('main form button[type=submit]').click();
  await admin.waitForLoadState('load');
  await admin.goto(base + '/administrator/index.php?option=com_content&task=article.edit&id=' + place);
  await admin.waitForFunction(() => window.tinymce?.get('jform_articletext')?.initialized);
  const zaal = pictures(await text())[0];
  await admin.evaluate(() => { const editor = tinymce.get('jform_articletext'); editor.setContent(editor.getContent().replace('<p>Een.</p>', '<p>Een.</p><hr id="system-readmore">')); editor.save(); Joomla.submitbutton('article.save'); });
  await admin.waitForURL(/view=articles/);
  await update(place, plain('verslag 2.md', '# Verslag\n\nEen nieuw.\n\n![Zaal](zaal.png)\n\nTwee.\n\n![Tuin](tuin.png)'));
  const renewed = await text();
  ok('new text', renewed.includes('Een nieuw.') && !renewed.includes('Een.<') && !renewed.includes('Verslag</h'), renewed);
  ok('added image stays', zaal && pictures(renewed).join() === zaal && /added earlier|eerder had toegevoegd/.test(await message()) && /tuin\.png/.test(await message()) && !/zaal\.png/.test(await message()), renewed + await message());
  ok('read more stays', /Een nieuw\.<\/p>\s*<hr id="system-readmore"/.test(renewed), renewed);
  await admin.evaluate(() => Joomla.submitbutton('article.save'));
  await admin.waitForURL(/view=articles/);
  await admin.goto(component);
  ok('update link', await admin.locator('#document-recent a[href*="target=update"]').count() > 0);
  await admin.click('#document-recent a[href*="article=' + place + '"]');
  await admin.waitForSelector('#jform_article_id', { state: 'attached' });
  ok('article is chosen already', await admin.inputValue('#jform_article_id') === place && await admin.inputValue('#jform_article') === 'Verslag', await admin.inputValue('#jform_article'));
  await admin.screenshot({ path: shots + '/update.png', fullPage: true });

  await admin.setViewportSize({ width: 390, height: 800 });
  await admin.goto(component);
  await admin.waitForTimeout(600);
  await admin.screenshot({ path: shots + '/telephone.png', fullPage: true });
  ok('fits a telephone', await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), await admin.evaluate(() => [...document.querySelectorAll('main *')].filter(e => e.getBoundingClientRect().right > innerWidth).map(e => e.tagName + '.' + e.className + e.getBoundingClientRect().right).join(' ')));
  ok('no errors of scripts', !errors.length, errors.join());
  console.log(failed ? failed + ' failed' : 'all passed');
  await browser.close();
  process.exit(failed ? 1 : 0);
})().catch(error => { console.log('STOP ' + error.stack); process.exit(1); });
