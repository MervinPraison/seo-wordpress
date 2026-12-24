/**
 * Exercise bounded AISEO browser restore reads with standard and malformed JSON files.
 * Run with node tests/backup-reader-test.js.
 */
'use strict';

const assert = require('node:assert/strict');
const { Blob } = require('node:buffer');

global.window = {};
require('../admin/js/aiseo-backup-reader');
const { readBatches } = window.aiseoBackupReader;

async function collect(file) {
    const rows = [];
    for await (const batch of readBatches(file)) {
        const parsed = JSON.parse(batch.json);
        assert.equal(batch.count, parsed.posts.length);
        assert.ok(batch.count <= 50);
        assert.ok(Buffer.byteLength(batch.json) <= 1024 * 1024);
        rows.push(...parsed.posts);
    }
    return rows;
}

async function main() {
    // The quote, backslash, surrogate pair and nested object exercise chunk boundaries.
    const value = '漢🙂\"\\[]{}:,' + 's'.repeat(69 * 1024);
    const rows = Array.from({ length: 81 }, (_, index) => ({
        post_id: index + 1,
        post_type: 'post',
        metadata: { meta_description: value, extra: { nested: [index] } }
    }));
    const backup = JSON.stringify({ extra: 'posts', posts: rows, post_count: rows.length, version: '1.2.0' });
    const file = new Blob([backup]);
    assert.ok(file.size > 5 * 1024 * 1024);
    let largestRead = 0;
    const tracked = {
        size: file.size,
        slice(start, end) {
            largestRead = Math.max(largestRead, end - start);
            return file.slice(start, end);
        }
    };
    assert.deepEqual(await collect(tracked), rows);
    assert.equal(largestRead, 64 * 1024);
    console.log('PASS Restores standard JSON over 5 MiB with 64 KiB reads and bounded request sizes.');

    const shortRows = Array.from({ length: 112 }, (_, index) => ({
        post_id: index + 1,
        metadata: { meta_title: value.slice(0, 8) }
    }));
    const sizes = [];
    for await (const batch of readBatches(new Blob([JSON.stringify({ posts: shortRows }, null, 2)]))) {
        sizes.push(batch.count);
    }
    assert.deepEqual(sizes, [50, 50, 12]);
    assert.deepEqual(await collect(new Blob(['\ufeff\n{"posts":[]}\r\n'])), []);
    console.log('PASS Splits small records at the exact post limit and accepts standard whitespace.');

    const savedRobots = {
        robots_index: null,
        robots_follow: '0',
        legacy_robots_index: '',
        legacy_robots_follow: 'nofollow'
    };
    const updatedRows = shortRows.map(post => ({ ...post, saved_robots: savedRobots }));
    const savedBackup = rows => new Blob([JSON.stringify({ posts: rows, post_count: rows.length, version: '1.3.0' })]);
    assert.deepEqual(await collect(savedBackup(updatedRows)), updatedRows);
    for (const invalidState of [null, [], {}, { ...savedRobots, robots_index: 1 }, { ...savedRobots, legacy_robots_follow: 'noindex' }]) {
        const invalidRows = updatedRows.slice();
        invalidRows[111] = { ...updatedRows[111], saved_robots: invalidState };
        await assert.rejects(collect(savedBackup(invalidRows)), SyntaxError);
    }
    await assert.rejects(collect(savedBackup([...updatedRows.slice(0, 111), shortRows[111]])), SyntaxError);
    await assert.rejects(collect(new Blob(['{"version":"1.3.0","posts":[],"version":"1.2.0"}'])), SyntaxError);
    console.log('PASS Preserves saved indexing rules through batching and rejects invalid rules during file validation.');

    for (const malformed of [
        backup.slice(0, -1),
        backup + ' {}',
        backup.replace('"post_count":81', '"post_count":82'),
        '{"posts":[],"posts":[]}',
        '{"posts":[],"post_count":0,"post_count":1}',
        '{"version":"1.2.0"}',
        '{"posts":[{"post_id":1,"metadata":null}]}',
        '{"posts":[{"post_id":1,"metadata":{}},]}',
        '{"posts":[],"post_count":NaN}',
        '{"posts":[] "post_count":0}'
    ]) {
        await assert.rejects(collect(new Blob([malformed])), SyntaxError);
    }
    await assert.rejects(collect(new Blob([Uint8Array.from([123, 0xc3, 34, 125])])), TypeError);
    const oversized = new Blob([JSON.stringify({
        posts: [{ post_id: 1, metadata: { meta_description: '🙂'.repeat(300000) } }]
    })]);
    await assert.rejects(collect(oversized), RangeError);
    console.log('PASS Rejects truncation, count mismatches, malformed input and oversized records in the validation pass.');
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
