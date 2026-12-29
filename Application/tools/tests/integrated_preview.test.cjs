const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const base = process.env.RF_PREVIEW_URL || 'http://127.0.0.1:8760';
const old = 'Prüfmuster für Köln und München: 42.';
const changed = 'Neue Quelle für Nürnberg: 84.';
(async () => {
 const browser = await chromium.launch({executablePath:process.env.RF_CHROMIUM, args:['--no-sandbox']});
 try {
 for (const [width,height] of [[1280,800],[390,844],[320,568]]) {
  const page = await browser.newPage({ viewport:{width,height},acceptDownloads:true });
  page.setDefaultTimeout(5000);
  const errors = [];
  const external = [];
  page.on('pageerror', e => errors.push(e.message));
  page.on('request', r => { if (!r.url().startsWith(base) && !r.url().startsWith('blob:')) external.push(r.url()); });
  const click = async (target) => { await target.focus(); await target.press('Enter'); };
  await page.goto(base + '/layout-alternatives.html');
  if (width === 390) await click(page.locator('#theme'));
  const menu = async name => {
   const roots = page.locator('#desktop-nav, #mobile-nav');
   const menuButton = roots.getByRole('button',{name,exact:true});
   const desktop = menuButton.first();
   if (!(await desktop.isVisible())) {
    const details = page.locator('.mobile-menu details');
    if (!(await details.evaluate(x=>x.open))) await click(details.locator('summary'));
    await click(menuButton.last());
   } else await click(desktop);
  };
  const back = () => click(page.locator('#workspace-return'));
  await menu('Account & security');
  const factorHelp = page.getByRole('button',{name:'Can’t use your authenticator?'});
  await click(factorHelp);
  assert.equal(await factorHelp.getAttribute('aria-expanded'),'true');
  assert.equal(await page.locator('#factor-guidance-title').evaluate(el=>el===el.ownerDocument.activeElement),true);
  await click(page.locator('#factor-backup'));
  assert.match(await page.locator('#factor-guidance-status').textContent(),/do not enter/i);
  await click(page.locator('#factor-no-backup'));
  assert.match(await page.locator('#factor-guidance-status').textContent(),/only administrator/);
  assert.equal(await page.locator('#entry-confirm').isVisible(),false);
  assert.equal(await page.locator('#factor-guidance input').count(),0);
  assert.ok(await page.locator('#factor-guidance').evaluate(el=>el.scrollWidth <= el.clientWidth + 1));
  await click(page.locator('#factor-back'));
  assert.equal(await factorHelp.getAttribute('aria-expanded'),'false');
  assert.equal(await factorHelp.evaluate(el=>el===el.ownerDocument.activeElement),true);
  await page.locator('#entry-route').selectOption({label:'Password reset'});
  await click(page.getByRole('button',{name:'Review sample entry'}));
  await click(page.locator('#entry-confirm'));
  assert.match(await page.locator('#entry-message').textContent(),/second factor is unchanged/);
  await menu('Overview');
  await page.locator('#dashboard-applications').getByText('Product Designer · Studio North',{exact:true}).waitFor();
  assert.ok((await page.locator('#dashboard-applications').textContent()).includes('Europe/Berlin'));
  await click(page.getByRole('button',{name:'Open German draft',exact:true}));
  const dashboardEditor = page.frameLocator('iframe[title="Resumes interactive preview"]');
  assert.equal(await dashboardEditor.locator('#draft-language').inputValue(),'de');
  await back();
  await click(page.getByRole('button',{name:'Review application: Product Designer · Studio North',exact:true}));
  const dashboardApps = page.frameLocator('iframe[title="Applications interactive preview"]');
  assert.equal(await dashboardApps.locator('#application').inputValue(),'active');
  await dashboardApps.locator('#action').fill('Review the portfolio examples');
  await dashboardApps.locator('#date').fill('2026-12-22');
  await dashboardApps.locator('#zone').selectOption('Europe/London');
  await click(dashboardApps.getByRole('button',{name:'Save follow-up',exact:true}));
  await back();
  assert.ok((await page.locator('#dashboard-applications').textContent()).includes('Review the portfolio examples'));
  assert.ok((await page.locator('#dashboard-applications').textContent()).includes('Europe/London'));
  await click(page.getByRole('button',{name:'Create application',exact:true}));
  assert.equal(await dashboardApps.locator('#job-role').evaluate(el=>el===el.ownerDocument.activeElement),true);
  assert.equal(await dashboardApps.locator('#new-application-panel').evaluate(el=>el.open),true);
  // QA-01: application creation feedback
  await dashboardApps.locator('#job-role').fill('QA Software Engineer');
  await dashboardApps.locator('#employer').fill('QA Sample Employer');
  await click(dashboardApps.getByRole('button',{name:'Create sample application',exact:true}));
  assert.equal(await dashboardApps.locator('#new-application-panel').evaluate(el=>el.open),false);
  assert.equal(await dashboardApps.locator('#create-result').isVisible(),true);
  assert.equal(await dashboardApps.locator('#create-result').textContent(),'Sample application created in Preparing. Nothing was sent.');
  assert.equal(await dashboardApps.locator('#application option:checked').textContent(),'QA Software Engineer · QA Sample Employer');
  assert.equal(await dashboardApps.locator('#application').evaluate(el=>el===el.ownerDocument.activeElement),true);
  await dashboardApps.locator('#application').selectOption('active');

  // QA-03: Follow-up browser validation
  {
    const application = dashboardApps.locator('#application');
    const action = dashboardApps.locator('#action');
    const date = dashboardApps.locator('#date');
    const zone = dashboardApps.locator('#zone');
    const dateError = dashboardApps.locator('#follow-date-error');
    const zoneError = dashboardApps.locator('#follow-zone-error');
    const result = dashboardApps.locator('#follow-result');
    const snapshot = dashboardApps.locator('#snapshot');
    const saveState = dashboardApps.locator('#application-save-state');
    const leaveReview = dashboardApps.locator('#application-leave-review');

    const save = dashboardApps.getByRole('button',{
      name:'Save follow-up',
      exact:true
    });

    const original = {
      action: await action.inputValue(),
      date: await date.inputValue(),
      zone: await zone.inputValue(),
      snapshot: await snapshot.textContent()
    };

    // T01: Inject invalid values for defensive validation.
    // Native date inputs normally sanitize impossible dates.
    await date.evaluate(el => {
      el.type = 'text';
      el.value = '2026-02-30';
      el.dispatchEvent(new Event('input',{bubbles:true}));
    });

    await zone.evaluate(el => {
      el.add(new Option('Invalid QA timezone','Invalid/Zone'));
      el.value = 'Invalid/Zone';
      el.dispatchEvent(new Event('change',{bubbles:true}));
    });

    await click(save);

    // T02: Independent accessible validation feedback.
    assert.equal(await dateError.isVisible(),true);
    assert.equal(await zoneError.isVisible(),true);
    assert.equal(await date.getAttribute('aria-invalid'),'true');
    assert.equal(await zone.getAttribute('aria-invalid'),'true');
    assert.equal(await date.getAttribute('aria-describedby'),'follow-date-error');
    assert.equal(await zone.getAttribute('aria-describedby'),'follow-zone-error');

    // T03: Focus moves to the first invalid field.
    assert.equal(
      await date.evaluate(el=>el===el.ownerDocument.activeElement),
      true
    );

    // T04: Invalid submission cannot change saved state.
    assert.equal(await snapshot.textContent(),original.snapshot);
    assert.match(await saveState.textContent(),/Unsaved application edits/);

    const previousDateError = await dateError.textContent();
    const previousZoneError = await zoneError.textContent();

    // T05: Unrelated action edits preserve both errors.
    await action.fill('QA-03 follow-up validation');

    assert.equal(await dateError.isVisible(),true);
    assert.equal(await zoneError.isVisible(),true);
    assert.equal(await dateError.textContent(),previousDateError);
    assert.equal(await zoneError.textContent(),previousZoneError);

    // T06: Correct the date independently.
    await date.evaluate(el => {
      el.type = 'date';
      el.value = '2027-01-15';
      el.dispatchEvent(new Event('input',{bubbles:true}));
    });

    assert.equal(await dateError.isVisible(),false);
    assert.equal(await date.getAttribute('aria-invalid'),null);
    assert.equal(await zoneError.isVisible(),true);
    assert.equal(await zone.getAttribute('aria-invalid'),'true');

    // An unresolved timezone must still prevent saving.
    await click(save);

    assert.equal(await snapshot.textContent(),original.snapshot);
    assert.equal(await zoneError.isVisible(),true);

    // T07: Correct the remaining timezone error.
    await zone.selectOption('UTC');

    assert.equal(await zoneError.isVisible(),false);
    assert.equal(await zone.getAttribute('aria-invalid'),null);
    assert.equal(await dateError.isVisible(),false);

    // Remove the synthetic invalid option.
    await zone.evaluate(el => {
      for (const option of Array.from(el.options)) {
        if (option.value === 'Invalid/Zone') option.remove();
      }
    });

    // T08: Save valid follow-up.
    await click(save);

    assert.equal(
      await result.textContent(),
      'Follow-up saved in this demo only. No reminder was scheduled.'
    );

    assert.match(await snapshot.textContent(),/QA-03 follow-up validation/);
    assert.match(await snapshot.textContent(),/2027-01-15/);
    assert.match(await snapshot.textContent(),/UTC/);
    assert.match(await saveState.textContent(),/All application edits saved/);

    const savedSnapshot = await snapshot.textContent();

    // Create another invalid unsaved edit.
    await zone.evaluate(el => {
      el.add(new Option('Invalid QA timezone','Invalid/Zone'));
      el.value = 'Invalid/Zone';
      el.dispatchEvent(new Event('change',{bubbles:true}));
    });

    await click(save);

    assert.equal(await zoneError.isVisible(),true);
    assert.equal(await snapshot.textContent(),savedSnapshot);

    // T09: Navigation guard and Stay operation.
    await application.selectOption('archived');

    assert.equal(await leaveReview.isVisible(),true);
    assert.equal(await application.inputValue(),'active');

    await click(dashboardApps.locator('#application-stay'));

    assert.equal(await leaveReview.isVisible(),false);
    assert.equal(await application.inputValue(),'active');
    assert.equal(await zoneError.isVisible(),true);
    assert.equal(await zone.inputValue(),'Invalid/Zone');

    // T10: Discard unsaved edits and switch application.
    await application.selectOption('archived');

    assert.equal(await leaveReview.isVisible(),true);

    await click(dashboardApps.locator('#application-discard'));

    assert.equal(await application.inputValue(),'archived');
    assert.equal(await leaveReview.isVisible(),false);
    assert.equal(await dateError.isVisible(),false);
    assert.equal(await zoneError.isVisible(),false);
    assert.equal(await date.getAttribute('aria-invalid'),null);
    assert.equal(await zone.getAttribute('aria-invalid'),null);

    // T11: Previously saved follow-up remains intact.
    await application.selectOption('active');

    assert.equal(await action.inputValue(),'QA-03 follow-up validation');
    assert.equal(await date.inputValue(),'2027-01-15');
    assert.equal(await zone.inputValue(),'UTC');
    assert.equal(await snapshot.textContent(),savedSnapshot);

    await zone.evaluate(el => {
      for (const option of Array.from(el.options)) {
        if (option.value === 'Invalid/Zone') option.remove();
      }
    });

    // Restore the original integration-test fixture.
    await action.fill(original.action);
    await date.fill(original.date);
    await zone.selectOption(original.zone);

    await click(save);

    assert.equal(await snapshot.textContent(),original.snapshot);
    assert.match(await saveState.textContent(),/All application edits saved/);

    console.log('QA-03: Follow-up browser validation PASS at '+width+'x'+height);
  }
  await back();
  await menu('Resumes');
  const editor = page.frameLocator('iframe[title="Resumes interactive preview"]');
  await editor.locator('#draft-language').selectOption('de');
  if (!(await editor.locator('#section-content').isVisible())) await click(editor.getByRole('button',{name:'Editor',exact:true}));
  await editor.locator('#section-content').fill(old);
  await click(editor.locator('#save-draft'));
  assert.match(await editor.locator('#save-status').textContent(), /saved/i);
  await back();
  await menu('My Files');
  await click(page.locator('#sample-file-form button'));
  await click(page.getByRole('button',{name:'Select material',exact:true}));
  await menu('Applications');
  const apps = page.frameLocator('iframe[title="Applications interactive preview"]');
  const German = await apps.locator('#material-version option').evaluateAll(options=>options.map(o=>o.value).find(v=>v.startsWith('editor-de-')));
  assert.ok(German);
  const selectedGerman = await apps.locator('#material-version option').evaluateAll(options=>options.map(o=>o.value).filter(v=>v.startsWith('editor-de-')).at(-1));
  assert.notEqual(German, selectedGerman);
  await apps.locator('#material-version').selectOption(selectedGerman);
  await apps.locator('#cover-version').selectOption('cover-de-v1');
  await apps.getByLabel('Work sample.pdf · My Files').check();
  await apps.locator('#submission-date').fill('2026-12-18');
  await apps.locator('#submission-channel').selectOption('portal');
  await apps.locator('#capture-outcome').selectOption('unknown');
  await click(apps.getByRole('button',{name:'Review exact copy'}));
  assert.ok((await apps.locator('#material-copy').textContent()).includes(old));
  await click(apps.locator('#confirm-capture'));
  await click(apps.locator('#check-capture'));
  assert.equal(await apps.locator('#capture-history details').count(),1);
  await back();
  await menu('Private profile');
  assert.match(await page.locator('#location-current').textContent(),/Private profile/);
  await page.locator('#profile-headline').fill('   ');
  await click(page.locator('#profile-save'));
  assert.equal(await page.locator('#profile-headline').getAttribute('aria-invalid'),'true');
  assert.equal(await page.locator('#profile-headline').evaluate(el=>el===el.ownerDocument.activeElement),true);
  await page.locator('#profile-headline').fill('Product designer');
  await page.locator('[name=summary]').fill(changed);
  await click(page.getByRole('button',{name:'Save profile'}));
  await menu('Resumes');
  assert.equal(await editor.locator('#section-content').inputValue(),old);
  await editor.locator('#section-content').fill(changed);
  await click(editor.locator('#save-draft'));
  await click(editor.getByRole('link',{name:'Try publication and sharing'}));
  const pub = page.frameLocator('iframe[title="Publication interactive preview"]');
  await pub.locator('#revision').selectOption(selectedGerman);
  await click(pub.locator('#review-publish'));
  assert.ok((await pub.locator('#review-content').textContent()).includes(old));
  await click(pub.locator('#confirm-publish'));
  await pub.locator('#access').check();
  await pub.locator('#protection').check();
  await pub.locator('#download').check();
  await click(pub.locator('#review-sharing'));
  await click(pub.locator('#confirm-share'));
  await click(pub.locator('#enter-recipient'));
  assert.equal(await pub.locator('#visitor-copy').textContent(),'');
  assert.equal(await page.locator('#workspace-return').isVisible(),false);
  await click(pub.locator('#verify-correct'));
  assert.ok((await pub.locator('#visitor-copy').textContent()).includes(old));
  const downloaded = page.waitForEvent('download');
  await click(pub.locator('#visitor-download'));
  const download = await downloaded;
  const content = execFileSync('pdftotext',[await download.path(),'-'],{encoding:'utf8'});
  assert.ok(content.includes(old), content);
  assert.ok(!content.includes(changed));
  await click(pub.locator('#leave-recipient'));
  await click(pub.locator('#withdraw'));
  await click(pub.locator('#confirm-withdraw'));
  await click(pub.locator('#enter-recipient'));
  assert.equal(await pub.locator('#visitor-copy').textContent(),'');
  assert.equal(await page.locator('#workspace-return').isVisible(),false);
  assert.equal(await pub.locator('#visitor-download').isVisible(),false);
  await click(pub.locator('#leave-recipient'));
  await back();
  await menu('Applications');
  assert.ok((await apps.locator('#capture-history').textContent()).includes(old));
  assert.ok(!(await apps.locator('#capture-history').textContent()).includes(changed));
  await back();
  await menu('ProjectForge');
  const forge = page.frameLocator('iframe[title="ProjectForge interactive preview"]');
  await forge.getByRole('heading',{name:'Core workspace'}).waitFor();
  if (width === 390 && await forge.locator('#theme').getAttribute('aria-pressed') === 'false') {
   await click(forge.locator('#theme'));
  }
  await click(forge.locator('#open-forge'));
  const notes = forge.getByRole('button',{name:'Sample notes',exact:true});
  await click(notes);
  assert.equal(await forge.locator('#breadcrumb').textContent(),'Sample notes / demo-r2 / README.md');
  await click(forge.locator('#history-panel summary'));
  const earlier = forge.getByRole('button',{name:/demo-r1/});
  const later = forge.getByRole('button',{name:/demo-r2/});
  assert.equal(await later.getAttribute('aria-pressed'),'true');
  const fileRows = forge.locator('#repository-file-list button');
  assert.equal(await fileRows.count(),2);
  assert.equal(await forge.locator('#rendered-file').isVisible(),true);
  assert.match(await forge.locator('#rendered-file h2').textContent(),/Sample notes/);
  await click(forge.locator('#reader-source'));
  assert.equal(await forge.locator('#preview').isVisible(),true);
  await click(forge.locator('#reader-rendered'));
  await forge.locator('#file-search').fill('docs/');
  assert.equal(await fileRows.count(),1);
  await forge.locator('#file-search').fill('no-such-file');
  assert.equal(await fileRows.count(),0);
  assert.equal(await forge.locator('#file-empty').isVisible(),true);
  await forge.locator('#file-search').fill('');
  assert.equal(await fileRows.count(),2);
  await click(fileRows.filter({hasText:'docs/review.md'}));
  assert.equal(await forge.locator('#repository-file').inputValue(),'docs/review.md');
  assert.equal(await fileRows.filter({hasText:'docs/review.md'}).getAttribute('aria-pressed'),'true');
  assert.match(await forge.locator('#preview').textContent(),/Synthetic acceptance notes/);
  await click(earlier);
  assert.equal(await earlier.getAttribute('aria-pressed'),'true');
  assert.equal(await forge.locator('#repository-revision').inputValue(),'demo-r1');
  assert.match(await forge.locator('#repo-files').textContent(),/docs\/review.md is not present in revision demo-r1/);
  assert.equal(await forge.locator('#preview').isVisible(),false);
  await click(later);
  assert.equal(await forge.locator('#repository-file').inputValue(),'docs/review.md');
  await click(fileRows.filter({hasText:'README.md'}));
  assert.match(await forge.locator('#preview').textContent(),/Two files/);
  await click(earlier);
  assert.match(await forge.locator('#preview').textContent(),/Fictional read-only content/);
  const overflow = await forge.locator('html').evaluate(el => [...el.querySelectorAll('body *')]
   .filter(node => node.getBoundingClientRect().right > el.clientWidth + 1)
   .slice(0, 10).map(node => node.id || node.tagName));
  assert.deepEqual(overflow, [], 'Forge repository should reflow without horizontal overflow');
  // Repository views preserve revision context and protect dirty issue edits.
  const filesView = forge.locator('[data-repository-view="files"]');
  const issuesView = forge.locator('[data-repository-view="issues"]');
  const gitView = forge.locator('[data-repository-view="git"]');
  assert.equal(await filesView.getAttribute('aria-pressed'),'true');
  assert.equal(await forge.locator('#issue-section').isVisible(),false);
  await click(gitView);
  assert.equal(await forge.locator('#git-review-form').isVisible(),true);
  assert.equal(await forge.locator('#preview').isVisible(),false);
  await click(filesView);
  assert.match(await forge.locator('#preview').textContent(),/Fictional read-only content/);
  assert.equal(await forge.locator('#repository-revision').inputValue(),'demo-r1');
  await click(issuesView);
  assert.equal(await forge.locator('#issue-section').isVisible(),true);
  assert.equal(await forge.locator('#issue-editor').isVisible(),false);
  await click(forge.locator('#new-issue'));
  assert.equal(await forge.locator('#issue-editor').isVisible(),true);
  await click(forge.locator('#issue-editor-close'));
  assert.equal(await forge.locator('#issue-editor').isVisible(),false);
  await click(forge.locator('#new-issue'));
  await forge.locator('#issue-title').fill('Unsaved navigation check');
  await click(filesView);
  assert.equal(await forge.locator('#leave-review').isVisible(),true);
  await click(forge.locator('#stay-issue'));
  assert.equal(await forge.locator('#issue-title').inputValue(),'Unsaved navigation check');
  await click(filesView);
  await click(forge.locator('#discard-issue'));
  assert.equal(await filesView.getAttribute('aria-pressed'),'true');
  assert.equal(await forge.locator('#issue-section').isVisible(),false);
  await click(issuesView);
  assert.equal(await forge.locator('#issue-title').inputValue(),'');

  // QA-02: isolated Forge field validation
  await click(forge.locator('#new-issue'));

  const issueTitle = forge.locator('#issue-title');
  const issueBody = forge.locator('#issue-body');
  const issueDue = forge.locator('#issue-due');
  const issueZone = forge.locator('#issue-zone');
  const titleError = forge.locator('#issue-error-title');
  const zoneError = forge.locator('#issue-error-zone');
  const issueSave = forge.locator('#issue-save');
  const qaIssueName = 'QA-02 validation isolation';

  // T01: Submit invalid title and incomplete due context.
  await issueTitle.fill('');
  await issueDue.fill('2027-01-15');
  await issueZone.selectOption('');
  await click(issueSave);

  assert.equal(await titleError.isVisible(),true);
  assert.equal(await zoneError.isVisible(),true);
  assert.equal(await issueTitle.getAttribute('aria-invalid'),'true');
  assert.equal(await issueZone.getAttribute('aria-invalid'),'true');
  assert.equal(await issueTitle.evaluate(el=>el===el.ownerDocument.activeElement),true);

  const originalTitleError = await titleError.textContent();
  const originalZoneError = await zoneError.textContent();

  // T02: Unrelated edits must preserve both errors.
  await issueBody.fill('Synthetic browser regression data.');

  assert.equal(await titleError.isVisible(),true);
  assert.equal(await zoneError.isVisible(),true);
  assert.equal(await titleError.textContent(),originalTitleError);
  assert.equal(await zoneError.textContent(),originalZoneError);

  // T03: Whitespace-only title remains invalid.
  await issueTitle.fill('   ');

  assert.equal(await titleError.isVisible(),true);
  assert.equal(await issueTitle.getAttribute('aria-invalid'),'true');
  assert.equal(await zoneError.isVisible(),true);

  // T04: Correct only the title.
  await issueTitle.fill(qaIssueName);

  assert.equal(await titleError.isVisible(),false);
  assert.equal(await issueTitle.getAttribute('aria-invalid'),null);
  assert.equal(await zoneError.isVisible(),true);
  assert.equal(await issueZone.getAttribute('aria-invalid'),'true');

  // T05: Invalid issue must not be created.
  await click(issueSave);

  assert.equal(await zoneError.isVisible(),true);
  assert.equal(await forge.getByRole('button',{name:/^#\d+ QA-02 validation isolation$/}).count(),0);

  // T06: Correct the dependent timezone.
  await issueZone.selectOption('Europe/Berlin');

  assert.equal(await zoneError.isVisible(),false);
  assert.equal(await issueZone.getAttribute('aria-invalid'),null);
  assert.equal(await issueDue.getAttribute('aria-invalid'),null);
  assert.equal(await titleError.isVisible(),false);

  // T07: Create the corrected issue.
  await click(issueSave);

  assert.match(await forge.locator('#issue-message').textContent(),/Issue #\d+ created\./);
  assert.equal(await forge.getByRole('button',{name:/^#\d+ QA-02 validation isolation$/}).count(),1);

  // T08: Validation feedback resets when opening a new issue.
  await click(forge.locator('#new-issue'));
  await click(issueSave);

  assert.equal(await titleError.isVisible(),true);

  await click(forge.locator('#new-issue'));

  assert.equal(await titleError.isVisible(),false);
  assert.equal(await zoneError.isVisible(),false);
  assert.equal(await issueTitle.getAttribute('aria-invalid'),null);
  assert.equal(await issueTitle.inputValue(),'');

  console.log('QA-02: Forge field validation isolation PASS at '+width+'x'+height);

  // The list and board must project the same issue identity and saved state.
  const listView = forge.locator('#issues-list-view');
  const boardView = forge.locator('#issues-board-view');
  const issueList = forge.locator('#issue-list');
  const itemName = /^#\d+ QA-02 validation isolation$/;

  assert.equal(await listView.getAttribute('aria-pressed'),'true');
  await click(issueList.getByRole('button',{name:itemName}));

  const row = issueList.locator('li[data-issue-id]').filter({hasText:qaIssueName});
  const issueId = await row.getAttribute('data-issue-id');

  assert.ok(issueId);
  assert.equal(await row.getAttribute('data-status'),'todo');

  await issueBody.fill('Updated from the shared editor.');
  await click(boardView);

  assert.equal(await forge.locator('#issue-list-panel').isVisible(),false);
  assert.equal(await issueBody.inputValue(),'Updated from the shared editor.');

  const boardRow = forge.locator('#board-todo li[data-issue-id="'+issueId+'"]');

  assert.equal(await boardRow.count(),1);

  await click(issueSave);
  await forge.locator('#issue-target').selectOption('in_progress');
  await click(forge.locator('#issue-move'));

  assert.equal(await boardRow.count(),0);
  assert.equal(await forge.locator('#board-in_progress li[data-issue-id="'+issueId+'"]').count(),1);

  await click(listView);

  assert.equal(await row.getAttribute('data-status'),'in_progress');
  assert.equal(await issueList.locator('li[data-issue-id="'+issueId+'"]').count(),1);
  assert.match(await row.textContent(),/In progress/);

  await click(row.getByRole('button',{name:itemName}));

  assert.equal(await issueBody.inputValue(),'Updated from the shared editor.');

  await issueTitle.fill('QA-02 synchronized issue');
  await click(issueSave);
  await click(boardView);

  const moved = forge.locator('#board-in_progress li[data-issue-id="'+issueId+'"]');

  assert.match(await moved.textContent(),/QA-02 synchronized issue/);

  await click(listView);

  assert.equal(await issueList.locator('li[data-issue-id="'+issueId+'"]').count(),1);

  console.log('Forge unified issue views PASS at '+width+'x'+height);

  const searchIssues = forge.locator('#issue-search');
  const statusFilter = forge.locator('#issue-filter-status');
  const priorityFilter = forge.locator('#issue-filter-priority');
  const assigneeFilter = forge.locator('#issue-filter-assignee');
  const filterCount = forge.locator('#issue-filter-count');

  await searchIssues.fill('  SYNCHRONIZED  ');

  assert.equal(await issueList.locator('li[data-issue-id]').count(),1);
  assert.equal(await filterCount.textContent(),'Showing 1 of 2 issues');

  await click(boardView);

  assert.equal(await forge.locator('#issue-board-panel li[data-issue-id]').count(),1);

  await statusFilter.selectOption('done');

  assert.equal(await forge.locator('#issue-board-panel li[data-issue-id]').count(),0);
  assert.equal(await filterCount.textContent(),'Showing 0 of 2 issues');

  await statusFilter.selectOption('in_progress');
  await priorityFilter.selectOption('High');

  assert.equal(await forge.locator('#issue-board-panel li[data-issue-id]').count(),0);

  await priorityFilter.selectOption('Normal');
  await assigneeFilter.selectOption('unassigned');

  assert.equal(await moved.count(),1);

  await click(listView);

  assert.equal(await issueList.locator('li[data-issue-id="'+issueId+'"]').count(),1);

  await click(forge.locator('#issue-filter-reset'));

  assert.equal(await filterCount.textContent(),'Showing 2 of 2 issues');
  assert.equal(await searchIssues.inputValue(),'');
  assert.equal(await statusFilter.inputValue(),'');
  assert.equal(await priorityFilter.inputValue(),'');
  assert.equal(await assigneeFilter.inputValue(),'');

  console.log('Forge shared issue filters PASS at '+width+'x'+height);

  const forgeColors = await forge.locator('#issue-save').evaluate(el => ({
    theme: el.ownerDocument.documentElement.dataset.theme,
    background: getComputedStyle(el).backgroundColor,
    foreground: getComputedStyle(el).color
  }));

  assert.equal(forgeColors.background,forgeColors.theme === 'dark' ? 'rgb(229, 215, 255)' : 'rgb(73, 66, 133)');
  assert.equal(forgeColors.foreground,forgeColors.theme === 'dark' ? 'rgb(45, 31, 66)' : 'rgb(255, 255, 255)');

  assert.equal(await forge.locator('.issue-editor').isVisible(),true);
  assert.equal(await forge.locator('.issue-overview').isVisible(),true);

  for (const view of [boardView,listView]) {
   await click(view);
   assert.equal(await forge.locator('html').evaluate(el => el.scrollWidth <= el.clientWidth + 1),true);
  }

  await click(forge.locator('#issue-editor-close'));
  assert.equal(await forge.locator('#issue-editor').isVisible(),false);
  assert.equal(await forge.locator('#new-issue').evaluate(el=>el===el.ownerDocument.activeElement),true);
  await click(forge.locator('[data-issue-status="in_progress"]'));
  assert.equal(await statusFilter.inputValue(),'in_progress');
  assert.equal(await forge.locator('[data-issue-status="in_progress"]').getAttribute('aria-pressed'),'true');
  await click(forge.locator('[data-issue-status=""]'));
  assert.equal(await statusFilter.inputValue(),'');
  console.log('Forge repository navigation and issue status PASS at '+width+'x'+height);
  console.log('Forge repository-first workspace PASS at '+width+'x'+height);
  console.log('Forge design system PASS at '+width+'x'+height);
  await click(forge.locator('#back-repos'));
  assert.ok(await notes.evaluate(el=>el===el.ownerDocument.activeElement));
  await click(forge.getByRole('button',{name:'Sample empty repository',exact:true}));
  assert.match(await forge.locator('#repo-files').textContent(),/no files/i);
  await click(issuesView);
  assert.equal(await issueList.locator('li[data-issue-id]').count(),0);
  assert.match(await issueList.textContent(),/No issues/);
  await click(forge.locator('#back-repos'));
  await click(forge.getByRole('button',{name:'Sample pending repository',exact:true}));
  assert.equal(await forge.locator('#revision-controls').isVisible(),false);
  assert.match(await forge.locator('#repo-context').textContent(),/creation is pending/i);
  assert.equal(await issuesView.isDisabled(),true);
  assert.equal(await filesView.getAttribute('aria-pressed'),'true');
  await back();
  await menu('Account & security');
  await page.locator('#account-screen').waitFor();
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth), true);
  assert.deepEqual(errors,[]);
  assert.deepEqual(external,[]);
  console.log(width+'×'+height+': exact German history, protected PDF, revocation, six destinations and exact Forge history verified');
  await page.close();
 }
 } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
