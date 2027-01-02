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
  const response = await page.goto(base + '/');
  assert.ok(response && response.ok());
  assert.equal(new URL(page.url()).pathname, '/');
  assert.equal(await page.locator('#dashboard-applications').count(), 1);
  assert.doesNotMatch(await page.title(), /Journey mockups/i);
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


  // J15: public direct demo remains unchanged. A distinct connected review
  // path lets the owner observe independent admission and safe Core return.
  const admissionFrame = page.frameLocator('iframe[title="ProjectForge admission review interactive preview"]');
  const openAdmission = async () => {
   const entry = page.locator('#open-forge-admission-review');
   const disclosure = page.locator('#open-forge-admission-review').locator('..');
   if (!(await disclosure.evaluate(el=>el.open))) await click(disclosure.locator('summary'));
   await entry.waitFor({state:'visible'});
   await click(entry);
   await admissionFrame.locator('#scenario').waitFor({state:'visible'});
   assert.equal(await admissionFrame.locator('html').getAttribute('data-entry-mode'),'access-test');
   assert.equal(await admissionFrame.locator('html').getAttribute('data-theme'),width === 390 ? 'dark' : 'light');
   assert.equal(await admissionFrame.locator('#repositories li').count(),0);
   assert.equal(await admissionFrame.locator('#repository').isVisible(),false);
  };
  for (const [scenario, message] of [['denied', /not entitled/i], ['unavailable', /unavailable/i]]) {
   await openAdmission();
   await admissionFrame.locator('#scenario').selectOption(scenario);
   await click(admissionFrame.locator('#open-forge'));
   await admissionFrame.locator('#gate-message').waitFor({state:'visible'});
   assert.match(await admissionFrame.locator('#gate-message').textContent(),message);
   assert.equal(await admissionFrame.locator('#workspace').isVisible(),false);
   assert.equal(await admissionFrame.locator('#repositories li').count(),0);
   assert.equal(await admissionFrame.locator('#preview').textContent(),'');
   await click(admissionFrame.locator('#return-gate'));
   await page.locator('#open-forge-workspace').waitFor({state:'visible'});
  }
  await openAdmission();
  await admissionFrame.locator('#scenario').selectOption('no-grants');
  await click(admissionFrame.locator('#open-forge'));
  assert.match(await admissionFrame.locator('#results').textContent(),/no repository grants/i);
  assert.equal(await admissionFrame.locator('#repositories li').count(),0);
  assert.equal(await admissionFrame.locator('#workspace-new').isVisible(),false);
  await back();
  await openAdmission();
  await admissionFrame.locator('#scenario').selectOption('allowed');
  await click(admissionFrame.locator('#open-forge'));
  await admissionFrame.getByRole('button',{name:'Sample notes',exact:true}).waitFor();
  await admissionFrame.locator('#filter').fill('nonexistent-fictional-repository');
  assert.match(await admissionFrame.locator('#results').textContent(),/No granted repositories match/i);
  assert.equal(await admissionFrame.locator('#repositories li').count(),0);
  await admissionFrame.locator('#filter').fill('');
  await click(admissionFrame.getByRole('button',{name:'Sample notes',exact:true}));
  assert.match(await admissionFrame.locator('#preview').textContent(),/Two files/);

  await click(admissionFrame.locator('[data-panel="access"]'));
  const reviewGit = async (operation, credential, host, expected, allowed = false) => {
   await admissionFrame.locator('#git-operation').selectOption(operation);
   await admissionFrame.locator('#git-credential').selectOption(credential);
   await admissionFrame.locator('#git-host').selectOption(host);
   await click(admissionFrame.getByRole('button',{name:'Review sample Git access'}));
   assert.match(await admissionFrame.locator('#git-review-result').textContent(),expected);
   assert.equal(await admissionFrame.locator('#git-next-step').isVisible(),allowed);
  };
  await reviewGit('push','write','accepted',/read-only/i);
  await reviewGit('clone','revoked','accepted',/revoked/i);
  await reviewGit('clone','other','accepted',/different repository/i);
  await reviewGit('clone','read','unavailable',/host result is unknown/i);
  await reviewGit('clone','read','accepted',/simulated host accepted/i,true);
  await click(admissionFrame.locator('#git-transfer-demo'));
  assert.match(await admissionFrame.locator('#git-transfer').textContent(),/No transfer was attempted/i);
  await click(admissionFrame.locator('#withdraw-access'));
  assert.match(await admissionFrame.locator('#gate-message').textContent(),/access was withdrawn/i);
  assert.equal(await admissionFrame.locator('#preview').textContent(),'');
  assert.equal(await admissionFrame.locator('#repository').isVisible(),false);
  assert.equal(await admissionFrame.locator('#git-next-step').isVisible(),false);
  await click(admissionFrame.locator('#return-gate'));
  await openAdmission();
  await click(admissionFrame.locator('#open-forge'));
  const newRepositoryName = 'Fictional repository validation';
  await click(admissionFrame.locator('#workspace-new'));
  await click(admissionFrame.getByRole('button',{name:'Request repository'}));
  assert.equal(await admissionFrame.locator('#creation-name').getAttribute('aria-invalid'),'true');
  await admissionFrame.locator('#creation-name').fill(newRepositoryName);
  await admissionFrame.locator('#creation-outcome').selectOption('lost-before');
  await click(admissionFrame.getByRole('button',{name:'Request repository'}));
  assert.match(await admissionFrame.locator('#creation-status').textContent(),/demo-request-1.*No response received/i);
  assert.equal(await admissionFrame.locator('#creation-retry').isVisible(),false);
  await click(admissionFrame.locator('#creation-check'));
  assert.match(await admissionFrame.locator('#creation-status').textContent(),/demo-request-1.*not accepted/i);
  await click(admissionFrame.locator('#creation-retry'));
  assert.match(await admissionFrame.locator('#creation-status').textContent(),/demo-request-1.*creation is pending/i);
  const newRepository = admissionFrame.getByRole('button',{name:newRepositoryName,exact:true});
  assert.equal(await newRepository.count(),1);
  await click(newRepository);
  assert.match(await admissionFrame.locator('#repo-context').textContent(),/creation is pending/i);
  assert.equal(await admissionFrame.locator('#git-fields').evaluate(el=>el.disabled),true);
  assert.equal(await admissionFrame.locator('#git-operation').isDisabled(),true);
  assert.equal(await admissionFrame.locator('#preview').isVisible(),false);
  await click(admissionFrame.locator('#back-repos'));
  await click(admissionFrame.locator('#creation-check'));
  assert.match(await admissionFrame.locator('#creation-status').textContent(),/demo-request-1.*ready/i);
  assert.equal(await newRepository.count(),1);
  await click(newRepository);
  assert.match(await admissionFrame.locator('#repo-context').textContent(),/Ready.*No initial revision or files/i);
  assert.equal(await admissionFrame.locator('#preview').isVisible(),false);
  // Outer navigation must not cause a stale admitted repository to reappear.
  await back();
  await openAdmission();
  await back();
  // The documented J15 review entry also runs the admission scenario, not the
  // default direct-access demo. Other Forge journeys keep their existing entry.
  await page.evaluate(() => { location.hash = 'J15'; });
  await admissionFrame.locator('#scenario').waitFor({state:'visible'});
  assert.equal(new URL(page.url()).hash,'#J15');
  await back();
  assert.equal(await page.locator('#location-current').textContent(),'Overview');
  console.log(`J15 independent admission and safe return PASS at ${width}x${height}`);

  // Navigate through the independent application detail workspace.
  const applicationPanel = async (frame, view) => {
    const link = frame.locator(
      `[data-detail-view="${view}"]`
    );

    await link.waitFor({state:'visible'});
    await click(link);

    assert.equal(
      await frame.locator('#application-detail-view')
        .getAttribute('data-active-panel'),
      view
    );

    assert.equal(
      await link.getAttribute('aria-current'),
      'page'
    );

    await frame.locator(
      `[data-detail-panel="${view}"]`
    ).first().waitFor({state:'visible'});
  };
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
  // J01: denial and expired entry fail closed, and password reset does not
  // remove the separate sample challenge. Recovery is single-use.
  const entryReview = page.getByRole('button',{name:'Review sample entry'});
  await page.locator('#entry-route').selectOption('signin');
  await page.locator('#entry-outcome').selectOption('denied');
  await click(entryReview);
  assert.match(await page.locator('#entry-message').textContent(),/No new workspace access/i);
  assert.equal(await page.locator('#entry-confirm').isVisible(),false);
  await page.locator('#entry-outcome').selectOption('expired');
  await click(entryReview);
  assert.match(await page.locator('#entry-message').textContent(),/expired/i);
  await click(page.locator('#entry-recovery'));
  assert.equal(await page.locator('#entry-route').inputValue(),'recover');
  await click(entryReview);
  await click(page.locator('#entry-confirm'));
  assert.equal(await page.locator('#entry-route').inputValue(),'signin');
  await page.locator('#entry-require-factor').check();
  await click(entryReview);
  await click(page.locator('#entry-confirm'));
  await page.locator('#factor-form').waitFor({state:'visible'});
  const verifyFactor = page.getByRole('button',{name:'Verify sample challenge'});
  await page.locator('#factor-method').selectOption('recovery');
  await page.locator('#factor-outcome').selectOption('expired');
  await click(verifyFactor);
  assert.match(await page.locator('#factor-feedback').textContent(),/expired/i);
  await click(page.locator('#factor-refresh'));
  await click(verifyFactor);
  assert.equal(await page.locator('#location-current').textContent(),'Overview');
  await menu('Account & security');
  await click(entryReview);
  await click(page.locator('#entry-confirm'));
  await click(verifyFactor);
  assert.match(await page.locator('#factor-feedback').textContent(),/already consumed/i);
  assert.equal(await page.locator('#account-screen').isVisible(),true);
  await page.locator('#factor-method').selectOption('factor');
  await click(verifyFactor);
  assert.equal(await page.locator('#location-current').textContent(),'Overview');
  // J13: reauthentication does not implicitly apply security changes.
  await menu('Account & security');
  const securityReview = page.getByRole('button',{name:'Review security action'});
  await page.locator('#security-action').selectOption('session');
  await page.locator('#auth-outcome').selectOption('expired');
  await click(securityReview);
  assert.match(await page.locator('#account-feedback').textContent(),/No change was made/i);
  await click(page.locator('#reauth'));
  assert.equal(await page.locator('#confirm-security').isVisible(),false);
  assert.match(await page.locator('#other-session').textContent(),/Active/);
  await click(securityReview);
  await click(page.locator('#apply-security'));
  assert.match(await page.locator('#other-session').textContent(),/Ended/);
  assert.match(await page.locator('#account-feedback').textContent(),/This browser remains signed in/i);
  // J14: member denial, target-specific review, stale reload, exact audit facts.
  assert.equal(await page.locator('#admin-controls').isVisible(),false);
  await page.locator('#admin-role').selectOption('admin');
  await page.locator('#admin-target').selectOption('member');
  await page.locator('#admin-action').selectOption('suspend');
  const adminReview = page.getByRole('button',{name:'Review sample account action'});
  await click(adminReview);
  assert.match(await page.locator('#admin-message').textContent(),/member@example.test at revision 1/i);
  await page.locator('#admin-outcome').selectOption('changed');
  await click(page.locator('#apply-admin'));
  assert.match(await page.locator('#admin-message').textContent(),/Nothing was recorded/i);
  assert.equal(await page.locator('#admin-records li').count(),0);
  await click(page.locator('#reload-admin'));
  await click(adminReview);
  assert.match(await page.locator('#admin-message').textContent(),/member@example.test at revision 2/i);
  await click(page.locator('#apply-admin'));
  assert.match(await page.locator('#admin-records li').textContent(),/member@example.test.*suspend.*suspended.*revision 3/i);
  await page.locator('#admin-action').selectOption('restore');
  await click(adminReview);
  await click(page.locator('#apply-admin'));
  assert.equal(await page.locator('#admin-records li').count(),2);
  assert.match(await page.locator('#admin-records li').first().textContent(),/suspended.*revision 3/i);
  assert.match(await page.locator('#admin-records li').last().textContent(),/active.*revision 4/i);
  await page.locator('#admin-role').selectOption('member');
  assert.equal(await page.locator('#admin-controls').isVisible(),false);
  assert.equal(await page.locator('#account-screen').evaluate(el=>el.scrollWidth <= el.clientWidth + 1),true);
  console.log(`J01/J13/J14 connected Core entry/security/admin PASS at ${width}x${height}`);
  await menu('Overview');
  const dashboardContainer = page.locator('#dashboard-applications');

  await dashboardContainer.locator(
    'button[aria-label^="Review application:"]'
  ).first().waitFor();

  assert.equal(
    await dashboardContainer.locator(
      'button[aria-label^="Review application:"]'
    ).count(),
    10
  );
  await click(page.getByRole('button',{name:'Open German draft',exact:true}));
  const dashboardEditor = page.frameLocator('iframe[title="Resumes interactive preview"]');
  assert.equal(await dashboardEditor.locator('#draft-language').inputValue(),'de');
  await back();
  await click(
    dashboardContainer.getByRole('button',{
      name:'View all applications',
      exact:true
    })
  );

  const dashboardApps = page.frameLocator(
    'iframe[title="Applications interactive preview"]'
  );

  await dashboardApps.locator('#application-index')
    .waitFor({state:'visible'});

  await dashboardApps.locator('#application-search')
    .fill('Product Designer · Studio North');

  const studioApplication = dashboardApps.getByRole('button',{
    name:'Product Designer · Studio North',
    exact:true
  });

  assert.equal(await studioApplication.count(), 1);

  await click(studioApplication);

  assert.equal(
    await dashboardApps.locator('#application-detail-view')
      .getAttribute('data-application-id'),
    'active'
  );
  await applicationPanel(dashboardApps,'follow-ups');

  assert.equal(
    await dashboardApps.locator('#zone').inputValue(),
    'Europe/Berlin'
  );

  await dashboardApps.locator('#action')
    .fill('Review the portfolio examples');

  // Use an intentionally early fictional date so the
  // target remains within the capped dashboard inventory.
  const dashboardTestDate = '2000-01-02';

  await dashboardApps.locator('#date')
    .fill(dashboardTestDate);
  await dashboardApps.locator('#zone').selectOption('Europe/London');
  await click(dashboardApps.getByRole('button',{name:'Save follow-up',exact:true}));
  await back();
  const updatedDashboardRow = dashboardContainer
    .locator('.dashboard-row')
    .filter({
      has: page.getByRole('button',{
        name:'Review application: Product Designer · Studio North',
        exact:true
      })
    });

  await updatedDashboardRow.waitFor({state:'visible'});

  assert.equal(await updatedDashboardRow.count(), 1);

  assert.ok(
    (await updatedDashboardRow.textContent())
      .includes('Review the portfolio examples'),
    'Updated action must appear in the correct application row'
  );

  assert.ok(
    (await updatedDashboardRow.textContent())
      .includes('Europe/London'),
    'Updated time zone must appear in the correct application row'
  );

  assert.equal(
    await updatedDashboardRow.locator('time')
      .getAttribute('datetime'),
    dashboardTestDate,
    'Updated due date must appear in the correct application row'
  );

  assert.equal(
    await dashboardContainer.locator(
      'button[aria-label^="Review application:"]'
    ).count(),
    10,
    'Updating a follow-up must preserve the dashboard limit'
  );

  console.log(
    'PASS: Exact follow-up update propagated to capped dashboard'
  );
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
  assert.equal(await dashboardApps.locator('#job').textContent(),'QA Software Engineer · QA Sample Employer');
  assert.equal(await dashboardApps.locator('#job').evaluate(el=>el===el.ownerDocument.activeElement),true);
  const openApplication = async (frame, title, scope = 'active') => {
    if (!(await frame.locator('#application-index').isVisible())) {
      await click(frame.locator('#show-applications'));
    }

    await frame.locator('#clear-application-filters').click();
    await frame.locator('#application-scope').selectOption(scope);

    // Locate the application across the complete paginated dataset.
    await frame.locator('#application-search').fill(title);

    assert.equal(
      await frame.getByRole('button',{
        name:title,
        exact:true
      }).count(),
      1,
      `Expected exactly one matching application: ${title}`
    );

    await click(frame.getByRole('button',{
      name:title,
      exact:true
    }));

    assert.equal(
      await frame.locator('#application-detail-view').isVisible(),
      true
    );

    assert.equal(
      await frame.locator('#application-index').isVisible(),
      false
    );
  };

  assert.equal(await dashboardApps.locator('#application').count(),0);

  await openApplication(
    dashboardApps,
    'Product Designer · Studio North'
  );

  // QA-03: Follow-up browser validation
  {
    await applicationPanel(dashboardApps,'follow-ups');

    const application = dashboardApps.locator('#application-detail-view');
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
    await click(dashboardApps.locator('#back-to-applications'));

    assert.equal(await leaveReview.isVisible(),true);
    assert.equal(await application.getAttribute('data-application-id'),'active');

    await click(dashboardApps.locator('#application-stay'));

    assert.equal(await leaveReview.isVisible(),false);
    assert.equal(await application.getAttribute('data-application-id'),'active');
    assert.equal(await zoneError.isVisible(),true);
    assert.equal(await zone.inputValue(),'Invalid/Zone');

    // T10: Discard unsaved edits and switch application.
    await click(dashboardApps.locator('#back-to-applications'));

    assert.equal(await leaveReview.isVisible(),true);

    await click(dashboardApps.locator('#application-discard'));

    assert.equal(await dashboardApps.locator('#application-index').isVisible(),true);

    await openApplication(
      dashboardApps,
      'Web Developer · Example Studio',
      'archive'
    );

    assert.equal(
      await application.getAttribute('data-application-id'),
      'archived'
    );
    await applicationPanel(dashboardApps,'follow-ups');

    assert.equal(await leaveReview.isVisible(),false);
    assert.equal(await dateError.isVisible(),false);
    assert.equal(await zoneError.isVisible(),false);
    assert.equal(await date.getAttribute('aria-invalid'),null);
    assert.equal(await zone.getAttribute('aria-invalid'),null);

    // T11: Previously saved follow-up remains intact.
    await openApplication(dashboardApps,'Product Designer · Studio North');
    await applicationPanel(dashboardApps,'follow-ups');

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
  assert.equal(await page.locator('#files-empty').isVisible(),true);
  await page.locator('#file-outcome').selectOption('interrupted');
  await click(page.locator('#sample-file-form button'));
  assert.equal(await page.getByRole('button',{name:'Select material',exact:true}).count(),0);
  await click(page.locator('#sample-file-form button'));
  assert.equal(await page.locator('#file-library li').count(),1);
  await click(page.getByRole('button',{name:'Check recorded outcome'}));
  assert.match(await page.locator('#files-feedback').textContent(),/No saved record found/i);
  await click(page.getByRole('button',{name:'Retry sample'}));
  assert.match(await page.locator('#files-feedback').textContent(),/No duplicate was created/i);
  assert.equal(await page.locator('#file-library li').count(),1);
  await click(page.getByRole('button',{name:'Select material',exact:true}));
  await menu('Applications');
  const apps = page.frameLocator('iframe[title="Applications interactive preview"]');
  await openApplication(apps,'Product Designer · Studio North');
  await applicationPanel(apps,'documents');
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
  await applicationPanel(apps,'submission-history');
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
  await editor.locator('#draft-language').selectOption('en');
  const englishBefore = await editor.locator('#section-content').inputValue();
  await editor.locator('#draft-language').selectOption('de');
  assert.equal(await editor.locator('#section-content').inputValue(),old);
  const comparisonDisclosure = editor.getByText('Review profile changes',{exact:true});
  if (!(await comparisonDisclosure.locator('..').evaluate(el=>el.open))) await click(comparisonDisclosure);
  assert.equal(await editor.locator('#apply-source-update').isDisabled(),true);
  assert.match(await editor.locator('#source-review-status').textContent(),/changed since this comparison/i);
  await click(editor.locator('#refresh-source-review'));
  assert.match(await editor.locator('#source-review-status').textContent(),/custom wording/i);
  assert.equal(await editor.locator('#section-content').inputValue(),old);
  await editor.locator('#draft-language').selectOption('en');
  assert.equal(await editor.locator('#section-content').inputValue(),englishBefore);
  await editor.locator('#draft-language').selectOption('de');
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
  await openApplication(apps,'Product Designer · Studio North');
  await applicationPanel(apps,'submission-history');
  assert.ok((await apps.locator('#capture-history').textContent()).includes(old));
  assert.ok(!(await apps.locator('#capture-history').textContent()).includes(changed));
  await back();
  await menu('ProjectForge');
  const forge = page.frameLocator('iframe[title="ProjectForge interactive preview"]');
  await forge.getByRole('heading',{name:'Sample notes',exact:true}).waitFor();
  assert.equal(await forge.locator('[data-panel="code"]').getAttribute('aria-pressed'),'true');
  // Public ProjectForge opens directly in the repository.
  assert.equal(await forge.locator('html').getAttribute('data-entry-mode'),'demo');
  // Light is the default; explicit workspace theme selection is inherited.
  assert.equal(await forge.locator('html').getAttribute('data-theme'),width === 390 ? 'dark' : 'light');
  assert.equal(await forge.locator('#open-forge').isVisible(),false);
  assert.equal(await forge.locator('.global-nav [data-core]').isVisible(),false);

  if (width === 390 && await forge.locator('#theme').getAttribute('aria-pressed') === 'false') {
   await click(forge.locator('#theme'));
  }

  const notes = forge.getByRole('button',{name:'Sample notes',exact:true});
  assert.equal(await forge.locator('#breadcrumb').textContent(),'Sample notes / demo-r2 / README.md');
  assert.equal(await forge.locator('#repository-revision').textContent(),'demo-r2');
  await forge.locator('#repository-file').selectOption('docs/review.md');
  assert.match(await forge.locator('#preview').textContent(),/Synthetic acceptance notes/);
  const history = forge.locator('#history-link');
  assert.equal(await history.textContent(),'2 commits');
  const earlier = forge.getByRole('button',{name:/Browse files at demo-r1/});
  const later = forge.getByRole('button',{name:/Browse files at demo-r2/});
  await click(history);
  assert.equal(await forge.locator('#code-panel').isVisible(),false);
  assert.equal(await forge.locator('#commits-panel').isVisible(),true);
  assert.equal(await forge.locator('[data-panel="commits"]').getAttribute('aria-pressed'),'true');
  assert.equal(await later.getAttribute('aria-current'),'true');
  assert.equal(await forge.locator('#revision-history li').count(),2);
  assert.equal(await forge.locator('#commit-pagination').isVisible(),false);
  assert.equal(await forge.locator('html').evaluate(el=>el.scrollWidth <= el.clientWidth),true);
  await click(earlier);
  assert.equal(await forge.locator('#commits-panel').isVisible(),false);
  assert.equal(await forge.locator('#repository-revision').textContent(),'demo-r1');
  assert.match(await forge.locator('#repo-files').textContent(),/docs\/review.md is not present in revision demo-r1/);
  assert.equal(await forge.locator('#preview').isVisible(),false);
  await click(history);
  assert.equal(await earlier.getAttribute('aria-current'),'true');
  await click(later);
  assert.equal(await forge.locator('#repository-file').inputValue(),'docs/review.md');
  await forge.locator('#repository-file').selectOption('README.md');
  assert.match(await forge.locator('#preview').textContent(),/Two files/);
  await click(history);
  await click(earlier);
  assert.match(await forge.locator('#preview').textContent(),/Fictional read-only content/);
  const overflow = await forge.locator('html').evaluate(el => [...el.querySelectorAll('body *')]
   .filter(node => node.getBoundingClientRect().right > el.clientWidth + 1)
   .slice(0, 10).map(node => node.id || node.tagName));
  assert.deepEqual(overflow, [], 'Forge repository should reflow without horizontal overflow');
  // The host frame must settle at content height instead of growing with its own viewport.
  const embeddedForge = page.locator('iframe[title="ProjectForge interactive preview"]');
  async function assertForgeFrameFits() {
    await embeddedForge.evaluate(async frame => {
      const doc = frame.contentDocument;
      const timeoutMs = 5000;
      const requiredStableFrames = 5;
      const started = performance.now();

      let stableFrames = 0;
      let previous = null;
      let current = null;

      const measure = () => ({
        frameHeight: frame.clientHeight,
        bodyHeight: Math.ceil(
          doc.body.getBoundingClientRect().height
        ),
        rootHeight: doc.documentElement.clientHeight,
        scrollHeight: doc.documentElement.scrollHeight,
        rootWidth: doc.documentElement.clientWidth,
        scrollWidth: doc.documentElement.scrollWidth
      });

      while (performance.now() - started < timeoutMs) {
        await new Promise(resolve =>
          requestAnimationFrame(resolve)
        );

        current = measure();

        const fits =
          current.frameHeight > 0 &&
          current.bodyHeight > 0 &&
          Math.abs(
            current.frameHeight - current.bodyHeight
          ) <= 4 &&
          current.scrollHeight <= current.rootHeight + 2 &&
          current.scrollWidth <= current.rootWidth + 2;

        const stable = previous !== null &&
          Math.abs(
            current.frameHeight - previous.frameHeight
          ) <= 2 &&
          Math.abs(
            current.bodyHeight - previous.bodyHeight
          ) <= 2 &&
          current.rootWidth === previous.rootWidth;

        stableFrames = fits && stable
          ? stableFrames + 1
          : 0;

        if (stableFrames >= requiredStableFrames) {
          break;
        }

        previous = current;
      }

      if (stableFrames < requiredStableFrames) {
        throw Error(
          'Embedded Forge height does not settle: ' +
          JSON.stringify({
            timeoutMs,
            stableFrames,
            previous,
            current
          })
        );
      }

      const bodyHeight = Math.ceil(
        doc.body.getBoundingClientRect().height
      );

      if (Math.abs(frame.clientHeight - bodyHeight) > 4)
        throw Error('Embedded Forge frame does not fit its natural content');

      if (doc.documentElement.scrollHeight >
          doc.documentElement.clientHeight + 2)
        throw Error('Embedded Forge has a nested vertical scrollbar');

      if (doc.documentElement.scrollWidth >
          doc.documentElement.clientWidth + 2)
        throw Error('Embedded Forge has a horizontal scrollbar');
    });
  }
  await assertForgeFrameFits();
  await click(history);
  await assertForgeFrameFits();
  await click(forge.locator('#commits-panel [data-go="code"]'));

  // QA-02: isolated Forge field validation
  await click(forge.locator('[data-panel="issues"]'));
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
  const longIssueBody = 'Synthetic browser regression data. ' + 'UnbrokenFictionalIdentifier'.repeat(12);
  await issueBody.fill(longIssueBody);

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

  // T07: Create the corrected issue and verify its dedicated page.
  await click(issueSave);

  assert.match(await forge.locator('#issue-message').textContent(),/Issue #\d+ created\./);

  const issueDetail = forge.locator('#issue-detail-page');
  const issueCompose = forge.locator('#issue-compose-page');
  const issueList = forge.locator('#issue-list-view');

  await issueDetail.waitFor({state:'visible'});

  assert.equal(await issueCompose.isVisible(),false);
  assert.equal(await issueList.isVisible(),false);
  assert.ok((await issueDetail.textContent()).includes(qaIssueName));
  assert.ok((await issueDetail.textContent()).includes(longIssueBody));
  await assertForgeFrameFits();
  assert.equal(await forge.locator('html').evaluate(el=>el.scrollWidth <= el.clientWidth),true);

  await click(issueDetail.getByRole('button',{name:/back/i}));
  await issueList.waitFor({state:'visible'});

  assert.equal(await forge.getByRole('button',{name:/^#\d+ QA-02 validation isolation$/}).count(),1);

  // T08: Validation feedback resets when opening a new issue.
  await click(forge.locator('#new-issue'));
  await issueCompose.waitFor({state:'visible'});
  await click(issueSave);

  assert.equal(await titleError.isVisible(),true);

  await click(issueCompose.getByRole('button',{name:/back/i}));
  await issueList.waitFor({state:'visible'});
  await click(forge.locator('#new-issue'));

  assert.equal(await titleError.isVisible(),false);
  assert.equal(await zoneError.isVisible(),false);
  assert.equal(await issueTitle.getAttribute('aria-invalid'),null);
  assert.equal(await issueTitle.inputValue(),'');

  console.log('QA-02: Forge field validation isolation PASS at '+width+'x'+height);
  // Drag changes status while preserving the same issue; select remains the keyboard/touch fallback.
  await click(forge.locator('[data-panel="projects"]'));
  await assertForgeFrameFits();
  const boardCard = forge.locator('#board-todo li').filter({hasText:qaIssueName});
  if (width >= 1000) {
   await boardCard.locator('.board-drag-handle').dragTo(forge.locator('#board-in_progress').locator('..'));
   const moved = forge.locator('#board-in_progress li').filter({hasText:qaIssueName});
   await moved.waitFor();
   assert.equal(await boardCard.count(),0);
   assert.match(await forge.locator('#issue-message').textContent(),/moved to In progress/);
   await click(moved.getByRole('button'));
  } else {
   await click(boardCard.getByRole('button'));
  }

  // Open the dedicated issue detail and editing pages.
  await issueDetail.waitFor({state:'visible'});
  assert.equal(await forge.locator('#board-view').isVisible(),false);

  await click(issueDetail.getByRole('button',{name:/edit/i}));
  await issueCompose.waitFor({state:'visible'});

  // Unsaved changes must prevent a status movement.
  await issueTitle.fill('Unsaved movement edit');
  await forge.locator('#issue-target').selectOption('done');
  await click(forge.locator('#issue-move'));

  assert.equal(await issueCompose.isVisible(),true);
  assert.equal(await issueTitle.inputValue(),'Unsaved movement edit');
  assert.equal(await forge.locator('#board-done li').filter({hasText:qaIssueName}).count(),0);

  // A concurrent edit invalidates the selected revision. Neither a stale
  // save nor stale movement should mutate the issue or board until reloaded.
  await issueTitle.fill(qaIssueName);
  await click(forge.locator('#issue-concurrent'));
  await issueTitle.fill('Stale editing attempt');
  await click(issueSave);
  assert.match(await forge.locator('#issue-message').textContent(),/changed elsewhere/i);
  assert.equal(await issueTitle.inputValue(),'Stale editing attempt');
  assert.equal(await forge.locator('#board-done li').filter({hasText:qaIssueName}).count(),0);
  await issueTitle.fill(qaIssueName);
  await forge.locator('#issue-target').selectOption('done');
  await click(forge.locator('#issue-move'));
  assert.match(await forge.locator('#issue-message').textContent(),/changed elsewhere/i);
  assert.equal(await forge.locator('#board-done li').filter({hasText:qaIssueName}).count(),0);
  await click(forge.locator('#issue-reload'));
  assert.equal(await issueTitle.inputValue(),qaIssueName);
  await forge.locator('#issue-target').selectOption('done');
  await click(forge.locator('#issue-move'));

  await issueDetail.waitFor({state:'visible'});
  assert.ok((await issueDetail.textContent()).includes(qaIssueName));

  assert.match(await forge.locator('#issue-message').textContent(),/moved to Done/);

  await click(issueDetail.getByRole('button',{name:/back/i}));
  await forge.locator('#board-view').waitFor({state:'visible'});

  assert.equal(await forge.locator('#board-done li').filter({hasText:qaIssueName}).count(),1);
  await assertForgeFrameFits();
  console.log('Kanban movement and single-scroll layout verified at '+width+'x'+height);


  await click(forge.locator('#back-repos'));
  assert.ok(await notes.evaluate(el=>el===el.ownerDocument.activeElement));
  await click(forge.getByRole('button',{name:'Sample empty repository',exact:true}));
  assert.match(await forge.locator('#repo-files').textContent(),/no files/i);
  await click(forge.locator('#back-repos'));
  await click(forge.getByRole('button',{name:'Sample pending repository',exact:true}));
  assert.equal(await forge.locator('#revision-controls').isVisible(),false);
  assert.match(await forge.locator('#repo-context').textContent(),/creation is pending/i);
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
