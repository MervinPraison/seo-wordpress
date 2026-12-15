/**
 * Playwright End-to-End Test Suite: All AISEO Admin Pages, XSS Neutralization,
 * and Gutenberg Sidebar + Metabox Save Round-Trip.
 *
 * Usage:
 *   npx playwright test tests/playwright/test-all-pages.spec.js
 *   npx playwright test tests/playwright/test-all-pages.spec.js --headed
 */

const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
require('dotenv').config({ path: path.resolve(__dirname, '../../.env') });

const WP_URL = (process.env.WP_URL || 'https://wordpress.test').replace(/\/+$/, '');
const USERNAME = process.env.WP_USERNAME || 'praison';
const PASSWORD = process.env.WP_PASSWORD || '';

const PHP_ERROR_PATTERN =
  /(?:Fatal error|Parse error|PHP Fatal error|PHP Parse error|PHP Warning|PHP Notice|PHP Deprecated|Uncaught Error|Uncaught Exception|There has been a critical error on this website|(?:Warning|Notice|Deprecated):\s+[^\n]+?\sin\s+\/[^\n]+?\son line\s+\d+)/i;

test.describe.serial('AISEO Admin Pages - Full Test Suite', () => {
  let context;
  let page;
  const consoleMessages = [];
  const consoleErrors = [];
  const pageErrors = [];
  const ajaxRequests = [];
  const failedAjaxResponses = [];

  /**
   * Assert that the current admin screen rendered cleanly with zero new console/page
   * errors, zero PHP warning/notice/fatal text, and 0px horizontal overflow.
   *
   * @param {number} prevConsoleErrCount
   * @param {number} prevPageErrCount
   * @param {number} prevFailedAjaxCount
   */
  async function assertCleanPage(prevConsoleErrCount, prevPageErrCount, prevFailedAjaxCount) {
    const bodyText = await page.locator('body').innerText();
    expect(bodyText, 'Body must not contain PHP Warning/Notice/Fatal errors').not.toMatch(PHP_ERROR_PATTERN);

    const overflowPx = await page.evaluate(() => {
      return document.documentElement.scrollWidth - document.documentElement.clientWidth;
    });
    expect(overflowPx, 'Page must have 0px horizontal overflow').toBeLessThanOrEqual(0);

    const newConsoleErrors = consoleErrors.slice(prevConsoleErrCount);
    expect(newConsoleErrors, 'Zero console errors expected on this screen').toEqual([]);

    const newPageErrors = pageErrors.slice(prevPageErrCount);
    expect(newPageErrors, 'Zero uncaught page errors expected on this screen').toEqual([]);

    const newFailedAjax = failedAjaxResponses.slice(prevFailedAjaxCount);
    expect(newFailedAjax, 'Zero failed AISEO AJAX responses expected').toEqual([]);
  }

  /**
   * Navigate to an AISEO admin tab and return error counter snapshots taken prior
   * to navigation.
   *
   * @param {string} tab
   */
  async function gotoAdminTab(tab) {
    const snapshot = {
      consoleErr: consoleErrors.length,
      pageErr: pageErrors.length,
      failedAjax: failedAjaxResponses.length,
    };

    const response = await page.goto(`${WP_URL}/wp-admin/admin.php?page=aiseo&tab=${encodeURIComponent(tab)}`, {
      waitUntil: 'networkidle',
    });
    expect(response, `Response for tab=${tab}`).not.toBeNull();
    expect(response.status(), `HTTP 200 expected for tab=${tab}`).toBeLessThan(400);
    await expect(page.locator('.aiseo-admin-wrap')).toBeVisible();

    return snapshot;
  }

  test.beforeAll(async ({ browser }) => {
    context = await browser.newContext({
      ignoreHTTPSErrors: true,
      viewport: { width: 1280, height: 900 },
      extraHTTPHeaders: {
        Accept: 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
      },
    });
    page = await context.newPage();

    page.on('console', (msg) => {
      const entry = {
        type: msg.type(),
        text: msg.text(),
        timestamp: new Date().toISOString(),
      };
      consoleMessages.push(entry);
      if (msg.type() === 'error') {
        consoleErrors.push(entry);
      }
    });

    page.on('pageerror', (err) => {
      pageErrors.push({
        message: err.message,
        stack: err.stack || '',
        timestamp: new Date().toISOString(),
      });
    });

    page.on('request', (request) => {
      if (request.url().includes('admin-ajax.php')) {
        const postData = request.postData() || '';
        if (postData.includes('aiseo_')) {
          ajaxRequests.push({
            url: request.url(),
            method: request.method(),
            postData: postData.substring(0, 200),
            timestamp: new Date().toISOString(),
          });
        }
      }
    });

    page.on('response', async (response) => {
      if (response.url().includes('admin-ajax.php')) {
        const postData = response.request().postData() || '';
        if (postData.includes('aiseo_')) {
          const status = response.status();
          if (status >= 400) {
            let body = '';
            try {
              body = (await response.text()).substring(0, 300);
            } catch (e) {
              body = '[unreadable response]';
            }
            failedAjaxResponses.push({
              status,
              postData: postData.substring(0, 120),
              body,
              timestamp: new Date().toISOString(),
            });
          }
        }
      }
    });

    // Authenticate into WordPress admin.
    await page.goto(`${WP_URL}/wp-admin`, { waitUntil: 'networkidle' });
    if (await page.locator('#user_login').isVisible()) {
      await page.fill('#user_login', USERNAME);
      await page.fill('#user_pass', PASSWORD);
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle' }),
        page.click('#wp-submit'),
      ]);
    }

    const cookies = await context.cookies();
    const wpCookies = cookies.filter((c) => c.name.includes('wordpress') || c.name.includes('wp-'));
    expect(wpCookies.length, 'WordPress auth cookies must be set after login').toBeGreaterThan(0);
    await expect(page.locator('#wpadminbar')).toBeVisible();
  });

  test.afterAll(async () => {
    const logPath = path.resolve(__dirname, '../logs/playwright-test-results.json');
    const logsDir = path.dirname(logPath);
    if (!fs.existsSync(logsDir)) {
      fs.mkdirSync(logsDir, { recursive: true });
    }

    fs.writeFileSync(
      logPath,
      JSON.stringify(
        {
          timestamp: new Date().toISOString(),
          consoleMessages,
          consoleErrors,
          pageErrors,
          ajaxRequests,
          failedAjaxResponses,
        },
        null,
        2
      )
    );

    if (page) {
      await page.close();
    }
    if (context) {
      await context.close();
    }
  });

  test('1. Dashboard - Overview headings, KPIs, and clean layout', async () => {
    const snap = await gotoAdminTab('dashboard');

    await expect(page.locator('.aiseo-overview-card h2')).toBeVisible();
    await expect(page.locator('.aiseo-overview-card h2')).toContainText(/Site SEO Overview/i);
    await expect(page.locator('.aiseo-score-ring-lg')).toBeVisible();
    await expect(page.locator('.aiseo-overview-kpis .aiseo-kpi-tile').first()).toBeVisible();

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('2. SEO Tools - Headings, subtabs, and metadata controls', async () => {
    const snap = await gotoAdminTab('seo-tools');

    await expect(page.locator('#aiseo-seotool-meta h2.aiseo-section-title')).toBeVisible();
    await expect(page.locator('#aiseo-meta-post-select')).toBeVisible();
    await expect(page.locator('button.aiseo-generate-meta[data-field="title"]')).toBeVisible();
    await expect(page.locator('button.aiseo-generate-meta[data-field="description"]')).toBeVisible();

    // Verify subtab switching works cleanly.
    await page.click('#aiseo-seotool-tab-analysis');
    await expect(page.locator('#aiseo-seotool-analysis')).toBeVisible();
    await expect(page.locator('#aiseo-analyze-post-select')).toBeVisible();

    await page.click('#aiseo-seotool-tab-meta');
    await expect(page.locator('#aiseo-seotool-meta')).toBeVisible();

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('3. AI Content - Studio tabs and post creator controls', async () => {
    const snap = await gotoAdminTab('ai-content');

    await expect(page.locator('#aiseo-tool-creator h3.aiseo-card-title')).toBeVisible();
    await expect(page.locator('#aiseo-create-post-form')).toBeVisible();
    await expect(page.locator('#aiseo-content-topic')).toBeVisible();
    await expect(page.locator('#aiseo-generate-content')).toBeVisible();

    // Verify subtab switching works cleanly.
    await page.click('#aiseo-ai-tab-rewriter');
    await expect(page.locator('#aiseo-tool-rewriter')).toBeVisible();
    await page.click('#aiseo-ai-tab-creator');
    await expect(page.locator('#aiseo-tool-creator')).toBeVisible();

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('4. Bulk Operations - KPIs, filters, and action controls', async () => {
    const snap = await gotoAdminTab('bulk-operations');

    await expect(page.locator('.aiseo-bulk-operations')).toBeVisible();
    await expect(page.locator('.aiseo-bulk-operations .aiseo-kpi-card').first()).toBeVisible();
    await expect(page.locator('#aiseo-bulk-search')).toBeVisible();
    await expect(page.locator('#aiseo-bulk-post-type')).toBeVisible();
    await expect(page.locator('#aiseo-bulk-generate-titles')).toBeVisible();
    await expect(page.locator('#aiseo-bulk-generate-descriptions')).toBeVisible();
    await expect(page.locator('#aiseo-bulk-analyze')).toBeVisible();
    await expect(page.locator('#aiseo-bulk-save-all')).toBeVisible();

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('5. Technical SEO - Redirects manager, refresh, and sitemap controls', async () => {
    const snap = await gotoAdminTab('technical-seo');

    await expect(page.locator('.aiseo-technical-seo h2.aiseo-section-title').first()).toContainText(/Redirects Manager/i);
    await expect(page.locator('#aiseo-redirect-form')).toBeVisible();
    await expect(page.locator('#aiseo_from_url')).toBeVisible();
    await expect(page.locator('#aiseo_to_url')).toBeVisible();
    await expect(page.locator('#aiseo-add-redirect, #aiseo-redirect-form button[type="submit"]').first()).toBeVisible();
    await expect(page.locator('#aiseo-refresh-redirects')).toBeVisible();
    await expect(page.locator('#aiseo-redirects-list')).toBeVisible();
    await expect(page.locator('#aiseo-regenerate-sitemap')).toBeVisible();

    // Click Refresh and verify AJAX redirect listing succeeds without errors.
    const refreshResponsePromise = page.waitForResponse(
      (res) =>
        res.url().includes('admin-ajax.php') &&
        (res.request().postData() || '').includes('action=aiseo_list_redirects')
    );
    await page.click('#aiseo-refresh-redirects');
    const refreshResponse = await refreshResponsePromise;
    expect(refreshResponse.status(), 'aiseo_list_redirects must return HTTP 200').toBe(200);
    await expect(page.locator('#aiseo-redirects-list')).toBeVisible();

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('6. Advanced - Custom post types, reports, keyword research, and briefs', async () => {
    const snap = await gotoAdminTab('advanced');

    await expect(page.locator('.aiseo-advanced h2.aiseo-section-title').first()).toBeVisible();
    await expect(page.locator('#aiseo-generate-report')).toBeVisible();
    await expect(page.locator('#aiseo-keyword-input')).toBeVisible();
    await expect(page.locator('#aiseo-research-keyword')).toBeVisible();
    await expect(page.locator('#aiseo-brief-form')).toBeVisible();

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('7. Monitoring - Search performance, 404 monitor, backlinks, competitors', async () => {
    const snap = await gotoAdminTab('monitoring');

    await expect(page.locator('#aiseo-mon-tab-gsc')).toBeVisible();
    await expect(page.locator('#aiseo-mon-tab-404')).toBeVisible();
    await expect(page.locator('#aiseo-mon-tab-backlinks')).toBeVisible();
    await expect(page.locator('#aiseo-mon-tab-competitors')).toBeVisible();
    await expect(page.locator('#aiseo-mon-panel-gsc')).toBeVisible();

    // Switch to 404 Monitor subtab and assert panel visibility.
    await page.click('#aiseo-mon-tab-404');
    await expect(page.locator('#aiseo-mon-panel-404')).toBeVisible();

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('8. Settings - Navigation sidebar, search, and section panels', async () => {
    const snap = await gotoAdminTab('settings');

    await expect(page.locator('.aiseo-settings')).toBeVisible();
    await expect(page.locator('#aiseo-settings-search')).toBeVisible();
    await expect(page.locator('#aiseo-settings-tab-general')).toBeVisible();
    await expect(page.locator('#aiseo-settings-tab-appearance')).toBeVisible();
    await expect(page.locator('#aiseo-settings-tab-social')).toBeVisible();
    await expect(page.locator('#aiseo-settings-tab-connections')).toBeVisible();
    await expect(page.locator('#aiseo-settings-tab-security')).toBeVisible();

    await page.click('#aiseo-settings-tab-security');
    await expect(page.locator('#aiseo-settings-security')).toBeVisible();

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('9. Security - Markdown and HTML XSS neutralization in AI Content output', async () => {
    const snap = await gotoAdminTab('ai-content');

    const maliciousPayload = [
      '# Safe Markdown Heading',
      '',
      'Safe **bold text** and `inline code` sample.',
      '',
      '<script>window.__aiseoXssExecuted = "script-tag";</script>',
      '<img src="x" onerror="window.__aiseoXssExecuted = \'img-onerror\'">',
      '[Dangerous JS Link](javascript:window.__aiseoXssExecuted="js-link")',
      '[Dangerous Data Link](data:text/html,<script>window.__aiseoXssExecuted="data-link"</script>)',
      '[Safe Documentation Link](https://seo.praison.ai/)',
      '',
      '- List item with <svg onload="window.__aiseoXssExecuted=\'svg-onload\'">',
    ].join('\n');

    const routeHandler = async (route) => {
      const postData = route.request().postData() || '';
      if (postData.includes('action=aiseo_generate_content')) {
        await route.fulfill({
          status: 200,
          contentType: 'application/json',
          body: JSON.stringify({
            success: true,
            data: { content: maliciousPayload },
          }),
        });
        return;
      }
      await route.continue();
    };

    await page.route('**/admin-ajax.php', routeHandler);

    try {
      // Clear XSS sentinel and enable controls in case no API key is configured in local test env.
      await page.evaluate(() => {
        delete window.__aiseoXssExecuted;
        const topicEl = document.getElementById('aiseo-content-topic');
        const btnEl = document.getElementById('aiseo-generate-content');
        if (topicEl) topicEl.disabled = false;
        if (btnEl) btnEl.disabled = false;
      });

      await page.fill('#aiseo-content-topic', 'XSS Neutralization Verification');
      await page.click('#aiseo-generate-content');

      const resultsBox = page.locator('#aiseo-post-creator-results');
      const resultContent = resultsBox.locator('.aiseo-result-content');
      await expect(resultsBox).toBeVisible();
      await expect(resultContent.locator('h2')).toContainText('Safe Markdown Heading');

      // Zero script execution.
      const xssTriggered = await page.evaluate(() => window.__aiseoXssExecuted || null);
      expect(xssTriggered, 'XSS payload must never execute').toBeNull();

      // Dangerous tags and schemes must not exist as live DOM elements/links.
      await expect(resultContent.locator('script')).toHaveCount(0);
      await expect(resultContent.locator('img')).toHaveCount(0);
      await expect(resultContent.locator('svg')).toHaveCount(0);
      await expect(resultContent.locator('a[href^="javascript:" i]')).toHaveCount(0);
      await expect(resultContent.locator('a[href^="data:" i]')).toHaveCount(0);

      // Safe Markdown elements must still render cleanly with safe link attributes.
      await expect(resultContent.locator('strong')).toContainText('bold text');
      await expect(resultContent.locator('code')).toContainText('inline code');
      const safeLink = resultContent.locator('a[href="https://seo.praison.ai/"]');
      await expect(safeLink).toBeVisible();
      await expect(safeLink).toHaveText('Safe Documentation Link');
      await expect(safeLink).toHaveAttribute('rel', /noopener/);

      // Dangerous links must degrade to inert text rather than clickable anchors.
      await expect(resultContent).toContainText('Dangerous JS Link');
      await expect(resultContent).toContainText('Dangerous Data Link');
    } finally {
      await page.unroute('**/admin-ajax.php', routeHandler);
    }

    await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
  });

  test('10. Editor - Gutenberg Sidebar + Metabox save round-trip without clobbering', async () => {
    const snap = {
      consoleErr: consoleErrors.length,
      pageErr: pageErrors.length,
      failedAjax: failedAjaxResponses.length,
    };

    const stamp = Date.now();
    const expected = {
      postTitle: `AISEO Roundtrip Test ${stamp}`,
      metaTitle: `Roundtrip SEO Title ${stamp}`,
      metaDescription: `Roundtrip meta description ${stamp} verifying sidebar and metabox stay synced.`,
      focusKeyword: `roundtrip keyword ${stamp}`,
      faqQuestion: `Does AISEO preserve FAQs on save ${stamp}?`,
      faqAnswer: `Yes, Gutenberg sidebar and classic metabox persist FAQs without clobbering ${stamp}.`,
    };

    let createdPostId = 0;

    async function waitForEditorReady() {
      await page.waitForFunction(() => {
        return Boolean(
          window.wp &&
            window.wp.data &&
            window.wp.data.select('core/editor') &&
            typeof window.wp.data.select('core/editor').getCurrentPostId === 'function'
        );
      }, { timeout: 20000 });

      // Dismiss Welcome Guide if shown.
      await page.evaluate(() => {
        try {
          if (window.wp.data.select('core/edit-post') && window.wp.data.select('core/edit-post').isFeatureActive('welcomeGuide')) {
            window.wp.data.dispatch('core/edit-post').toggleFeature('welcomeGuide');
          }
        } catch (e) {
          // Ignore if welcomeGuide feature is absent in this WP version.
        }
      });
    }

    async function openAiseoSidebar() {
      await page.evaluate(() => {
        if (window.wp && window.wp.data) {
          const dispatch = window.wp.data.dispatch('core/edit-post') || window.wp.data.dispatch('core/editor');
          if (dispatch && typeof dispatch.openGeneralSidebar === 'function') {
            dispatch.openGeneralSidebar('aiseo-seo-fields/aiseo-unified-sidebar');
          }
        }
      });
      await expect(page.locator('.aiseo-sidebar-tabs')).toBeVisible({ timeout: 15000 });
    }

    async function saveEditorAndWait() {
      await page.evaluate(() => {
        window.wp.data.dispatch('core/editor').savePost();
      });

      await page.waitForFunction(() => {
        const editor = window.wp.data.select('core/editor');
        return (
          editor &&
          !editor.isSavingPost() &&
          !editor.isAutosavingPost() &&
          editor.getCurrentPostId() > 0
        );
      }, { timeout: 25000 });

      // Allow any parallel metabox form save request to settle.
      await page.waitForLoadState('networkidle');
    }

    try {
      const response = await page.goto(`${WP_URL}/wp-admin/post-new.php`, { waitUntil: 'networkidle' });
      expect(response).not.toBeNull();
      expect(response.status()).toBeLessThan(400);

      await waitForEditorReady();

      // Set post title via Gutenberg store so the draft can be saved cleanly.
      await page.evaluate((title) => {
        window.wp.data.dispatch('core/editor').editPost({ title });
      }, expected.postTitle);

      // Open the unified Praison AI SEO Gutenberg sidebar and fill fields via UI controls.
      await openAiseoSidebar();
      const sidebar = page.locator('.interface-complementary-area');

      await sidebar.getByLabel('Focus keyword', { exact: true }).fill(expected.focusKeyword);
      await sidebar.getByLabel('SEO title', { exact: true }).fill(expected.metaTitle);
      await sidebar.getByLabel('Meta description', { exact: true }).fill(expected.metaDescription);

      // Switch to Schema tab inside Gutenberg sidebar and add an FAQ item.
      await sidebar.getByRole('tab', { name: /^Schema$/i }).click();
      await sidebar.getByRole('button', { name: /\+ Add Question/i }).click();
      const faqRow = sidebar.locator('.aiseo-sidebar-faq .aiseo-faq-row').first();
      await expect(faqRow).toBeVisible();
      await faqRow.locator('input[type="text"]').fill(expected.faqQuestion);
      await faqRow.locator('textarea').fill(expected.faqAnswer);

      // First save + capture created post ID.
      await saveEditorAndWait();
      createdPostId = await page.evaluate(() => window.wp.data.select('core/editor').getCurrentPostId());
      expect(createdPostId, 'Created post ID must be positive').toBeGreaterThan(0);

      // Open the editor via the dashboard's SEO link with the sidebar closed.
      await page.evaluate(() => {
        const editorInterface = window.wp.data.dispatch('core/interface');
        if (editorInterface && editorInterface.disableComplementaryArea) {
          editorInterface.disableComplementaryArea('core');
        } else {
          window.wp.data.dispatch('core/edit-post').closeGeneralSidebar();
        }
      });
      await expect(page.locator('.aiseo-sidebar-tabs')).toBeHidden();
      await page.goto(`${WP_URL}/wp-admin/post.php?post=${createdPostId}&action=edit&aiseo_panel=seo`, { waitUntil: 'networkidle' });
      await waitForEditorReady();
      await expect(page.locator('.aiseo-sidebar-tabs')).toBeVisible({ timeout: 15000 });

      const assertPersistedMeta = async (phaseLabel) => {
        // 1) Verify Gutenberg editor REST meta store.
        const storeMeta = await page.evaluate(() => {
          return window.wp.data.select('core/editor').getEditedPostAttribute('meta') || {};
        });
        expect(storeMeta._aiseo_meta_title, `${phaseLabel}: store _aiseo_meta_title`).toBe(expected.metaTitle);
        expect(storeMeta._aiseo_meta_description, `${phaseLabel}: store _aiseo_meta_description`).toBe(expected.metaDescription);
        expect(storeMeta._aiseo_focus_keyword, `${phaseLabel}: store _aiseo_focus_keyword`).toBe(expected.focusKeyword);
        expect(Array.isArray(storeMeta._aiseo_faqs), `${phaseLabel}: store _aiseo_faqs is array`).toBe(true);
        expect(storeMeta._aiseo_faqs.length, `${phaseLabel}: store _aiseo_faqs length`).toBeGreaterThanOrEqual(1);
        expect(storeMeta._aiseo_faqs[0].question, `${phaseLabel}: store FAQ question`).toBe(expected.faqQuestion);
        expect(storeMeta._aiseo_faqs[0].answer, `${phaseLabel}: store FAQ answer`).toBe(expected.faqAnswer);

        // 2) Verify classic metabox inputs rendered below the block editor match without clobbering.
        const metabox = page.locator('#aiseo_metabox');
        if ((await metabox.count()) > 0) {
          await expect(page.locator('#aiseo_meta_title')).toHaveValue(expected.metaTitle);
          await expect(page.locator('#aiseo_meta_description')).toHaveValue(expected.metaDescription);
          await expect(page.locator('#aiseo_focus_keyword')).toHaveValue(expected.focusKeyword);

          await page.locator('#aiseo-tab-schema').click();
          await expect(page.locator('#aiseo-panel-schema')).toBeVisible();
          await expect(page.locator('#aiseo-faq-rows input[name="aiseo_faq_question[]"]').first()).toHaveValue(expected.faqQuestion);
          await expect(page.locator('#aiseo-faq-rows textarea[name="aiseo_faq_answer[]"]').first()).toHaveValue(expected.faqAnswer);
        }
      };

      await assertPersistedMeta('After 1st save + reload');

      // Trigger a second save (with the classic metabox present in DOM) and reload again
      // to guarantee metabox save_post does not clobber Gutenberg sidebar meta.
      await page.evaluate((title) => {
        window.wp.data.dispatch('core/editor').editPost({ title: `${title} (resave)` });
      }, expected.postTitle);
      await saveEditorAndWait();

      await page.goto(`${WP_URL}/wp-admin/post.php?post=${createdPostId}&action=edit`, { waitUntil: 'networkidle' });
      await waitForEditorReady();
      await openAiseoSidebar();

      await assertPersistedMeta('After 2nd save + reload');
      await assertCleanPage(snap.consoleErr, snap.pageErr, snap.failedAjax);
    } finally {
      if (createdPostId > 0) {
        await page.evaluate(async (postId) => {
          if (window.wp && window.wp.apiFetch) {
            try {
              await window.wp.apiFetch({
                path: `/wp/v2/posts/${postId}?force=true`,
                method: 'DELETE',
              });
            } catch (e) {
              // Best-effort cleanup.
            }
          }
        }, createdPostId);
      }
    }
  });

  test('11. Summary - Assert zero console, page, and AJAX errors across suite', async () => {
    expect(consoleErrors, 'Suite must produce zero browser console errors').toEqual([]);
    expect(pageErrors, 'Suite must produce zero uncaught page errors').toEqual([]);
    expect(failedAjaxResponses, 'Suite must produce zero failed AISEO AJAX responses').toEqual([]);
  });
});
