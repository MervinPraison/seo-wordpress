/**
 * Run with node migration-recovery.cjs from tests/playwright after npm install.
 * Supply WP_URL, WP_USERNAME and WP_PASSWORD for an isolated WordPress site.
 * Migration responses are stubbed. The WordPress admin page and scripts are real.
 */
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const site = (process.env.WP_URL || '').replace(/\/+$/, '');
const username = process.env.WP_USERNAME;
const password = process.env.WP_PASSWORD;
assert(site && username && password, 'Supply credentials for a disposable WordPress fixture.');

async function recoverInBrowser() {
    const browser = await chromium.launch({
        executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined
    });
    try {
        const page = await browser.newPage({ ignoreHTTPSErrors: true });
        const admin = site + '/wp-admin/admin.php?page=aiseo';
        await page.goto(site + '/wp-login.php?redirect_to=' + encodeURIComponent(admin));
        await page.locator('#user_login').fill(username);
        await page.locator('#user_pass').fill(password);
        await page.locator('#wp-submit').click();
        await page.waitForURL(/wp-admin/);
        await page.goto(admin + '&tab=bulk-operations#aiseo-migration');
        await page.getByRole('heading', { name: 'Import from Other SEO Plugins' }).waitFor();

        const requests = [];
        let failNext = true;
        let failFirstBatch = false;
        let failSettings = false;
        const settingsRequests = [];
        await page.route('**/wp-admin/admin-ajax.php', async (route) => {
            const params = new URLSearchParams(route.request().postData() || '');
            if (params.get('action') !== 'aiseo_import_seo') {
                return route.continue();
            }
            if (params.get('skip_posts') === '1') {
                settingsRequests.push({
                    terms: params.get('include_terms') === '1',
                    preview: params.get('dry_run') === '1',
                    afterId: params.get('after_id')
                });
                if (failSettings) {
                    failSettings = false;
                    return route.fulfill({ status: 503 });
                }
                return route.fulfill({ json: { success: true, data: { terms: 1 } } });
            }
            const cursor = Number(params.get('after_id'));
            const preview = params.get('dry_run') === '1';
            requests.push({ cursor, preview, publishedOnly: params.get('published_only') === '1' });
            if (failNext && (cursor > 0 || failFirstBatch)) {
                failNext = false;
                return route.fulfill({ status: 503 });
            }
            return route.fulfill({
                json: {
                    success: true,
                    data: {
                        count: 1,
                        has_more: !cursor,
                        next_after_id: cursor || 42,
                        fields: { 'post.meta_title': { changed: 1 } }
                    }
                }
            });
        });

        const preview = () => page.getByRole('button', { name: 'Preview import from Yoast SEO' }).click();
        const retry = page.getByRole('button', { name: 'Retry current batch' });
        const resume = page.getByRole('button', { name: 'Resume migration' });
        const apply = page.getByRole('button', { name: 'Apply this import' });
        const complete = page.getByText(/Import finished/);
        await page.locator('#aiseo-import-published').check();
        await preview();
        await retry.waitFor();
        assert.equal(requests.length, 2);

        await page.reload();
        await resume.waitFor();
        assert.equal(requests.length, 2);
        assert(await page.locator('#aiseo-import-published').isChecked());
        await resume.click();
        await apply.waitFor();
        assert.deepEqual(requests[2], { cursor: 42, preview: true, publishedOnly: true });
        assert.equal(await page.getByText('Posts: 2', { exact: true }).count(), 1);

        failNext = true;
        await apply.click();
        await retry.waitFor();
        const requestCount = requests.length;
        await page.reload();
        await resume.waitFor();
        assert.equal(requests.length, requestCount);
        await resume.click();
        await complete.waitFor();
        assert.deepEqual(requests[requestCount], { cursor: 42, preview: false, publishedOnly: true });
        assert.equal(await page.getByText('Posts: 2', { exact: true }).count(), 1);

        failNext = true;
        await preview();
        await retry.waitFor();
        await page.reload();
        await page.getByRole('button', { name: 'Discard saved progress' }).click();
        await page.reload();
        assert.equal(await resume.count(), 0);

        failNext = true;
        await preview();
        await retry.waitFor();
        await page.evaluate(() => {
            const key = Object.keys(sessionStorage).find(key => key.startsWith('aiseo:migration:v1:'));
            const checkpoint = JSON.parse(sessionStorage.getItem(key));
            checkpoint.updated_at -= 25 * 60 * 60 * 1000;
            sessionStorage.setItem(key, JSON.stringify(checkpoint));
        });
        await page.reload();
        assert.equal(await resume.count(), 0);

        await page.locator('label[for="aiseo-import-terms"]').click();
        assert(await page.locator('#aiseo-import-terms').isChecked());
        failSettings = true;
        await preview();
        await retry.waitFor();
        const postsBeforeResume = requests.length;
        await page.reload();
        await resume.click();
        await apply.waitFor();
        assert.equal(requests.length, postsBeforeResume);
        assert.deepEqual(settingsRequests, [
            { terms: true, preview: true, afterId: null },
            { terms: true, preview: true, afterId: null }
        ]);
        assert.equal(await page.getByText('Taxonomy terms: 1', { exact: true }).count(), 1);

        await page.addInitScript(() => {
            const setItem = Storage.prototype.setItem;
            Storage.prototype.setItem = function (key, value) {
                if (String(key).startsWith('aiseo:migration:v1:')) {
                    throw new DOMException('Storage blocked by test', 'QuotaExceededError');
                }
                return setItem.call(this, key, value);
            };
        });
        await page.reload();
        failNext = true;
        failFirstBatch = true;
        await preview();
        await retry.click();
        await apply.waitFor();

        console.log('PASS preview and apply reload recovery, selected scope, aggregate counts, separate settings retry, expiry, discard, and same-page retry without storage');
    } finally {
        await browser.close();
    }
}

recoverInBrowser().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
