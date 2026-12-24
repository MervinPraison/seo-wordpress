/**
 * Read the posts array of a standard AISEO JSON backup without loading the entire file.
 * @package AISEO
 */
(function (window) {
    'use strict';

    const chunkBytes = 64 * 1024;
    const maxBatchBytes = 1024 * 1024;
    const maxBatchRows = 50;
    const savedRobotsVersion = '1.3.0';
    const savedRobotsValues = {
        robots_index: [null, '', '0', '1'],
        robots_follow: [null, '', '0', '1'],
        legacy_robots_index: [null, '', 'index', 'noindex'],
        legacy_robots_follow: [null, '', 'follow', 'nofollow']
    };

    function readTokens(file) {
        const decoder = new TextDecoder('utf-8', { fatal: true });
        const whitespace = /[\t\n\r ]/;
        let buffer = '';
        let position = 0;
        let offset = 0;

        async function refill() {
            while (position === buffer.length && offset < file.size) {
                const end = Math.min(offset + chunkBytes, file.size);
                const bytes = await file.slice(offset, end).arrayBuffer();
                offset = end;
                buffer = decoder.decode(bytes, { stream: offset < file.size });
                position = 0;
            }
            return position < buffer.length;
        }

        async function peek() {
            while (await refill()) {
                while (position < buffer.length && whitespace.test(buffer[position])) {
                    position++;
                }
                if (position < buffer.length) {
                    return buffer[position];
                }
            }
            return '';
        }

        async function take(expected) {
            if (await peek() !== expected) {
                throw new SyntaxError('Unexpected backup token');
            }
            position++;
        }

        async function value() {
            await peek();
            let raw = '';
            let depth = 0;
            let quoted = false;
            let escaped = false;

            while (await refill()) {
                const start = position;
                for (; position < buffer.length; position++) {
                    const character = buffer[position];
                    if (quoted) {
                        if (escaped) {
                            escaped = false;
                        } else if (character === '\\') {
                            escaped = true;
                        } else if (character === '"') {
                            quoted = false;
                        }
                    } else if (depth === 0 && (whitespace.test(character) || ',:]}'.includes(character))) {
                        break;
                    } else if (character === '"') {
                        quoted = true;
                    } else if (character === '[' || character === '{') {
                        depth++;
                    } else if (character === ']' || character === '}') {
                        depth--;
                    }
                }

                raw += buffer.slice(start, position);
                if (raw.length > maxBatchBytes) {
                    throw new RangeError('Backup JSON value exceeds 1 MB');
                }
                if (position < buffer.length) {
                    break;
                }
            }

            return JSON.parse(raw);
        }

        return { peek, take, value };
    }

    function isBackupPost(post) {
        const id = post && post.post_id;
        const validId = typeof id === 'number' || (typeof id === 'string' && /^[1-9]\d*$/.test(id));
        if (!validId || !Number.isSafeInteger(Number(id)) || Number(id) <= 0
            || post.metadata === null || typeof post.metadata !== 'object') {
            return false;
        }
        if (!Object.prototype.hasOwnProperty.call(post, 'saved_robots')) {
            return true;
        }
        const state = post.saved_robots;
        return state !== null && typeof state === 'object' && !Array.isArray(state)
            && Object.keys(savedRobotsValues).every(function (field) {
                return savedRobotsValues[field].includes(state[field]);
            });
    }

    async function* readRows(file) {
        const tokens = readTokens(file);
        let hasPosts = false;
        let expectedRows;
        let version;
        let hasVersion = false;
        let missingSavedRobots = false;
        let rows = 0;

        await tokens.take('{');
        if (await tokens.peek() !== '}') {
            while (true) {
                if (await tokens.peek() !== '"') {
                    throw new SyntaxError('Expected a backup property name');
                }
                const key = await tokens.value();
                await tokens.take(':');

                if (key === 'posts') {
                    if (hasPosts) {
                        throw new SyntaxError('Duplicate backup post array');
                    }
                    hasPosts = true;
                    await tokens.take('[');
                    if (await tokens.peek() !== ']') {
                        while (true) {
                            const post = await tokens.value();
                            if (!isBackupPost(post)) {
                                throw new SyntaxError('Invalid backup post row');
                            }
                            missingSavedRobots = missingSavedRobots || !Object.prototype.hasOwnProperty.call(post, 'saved_robots');
                            rows++;
                            yield post;
                            if (await tokens.peek() !== ',') {
                                break;
                            }
                            await tokens.take(',');
                        }
                    }
                    await tokens.take(']');
                } else {
                    const value = await tokens.value();
                    if (key === 'post_count') {
                        if (expectedRows !== undefined || !Number.isSafeInteger(value) || value < 0) {
                            throw new SyntaxError('Invalid backup post count');
                        }
                        expectedRows = value;
                    } else if (key === 'version') {
                        if (hasVersion) {
                            throw new SyntaxError('Duplicate backup version');
                        }
                        version = value;
                        hasVersion = true;
                    }
                }

                if (await tokens.peek() !== ',') {
                    break;
                }
                await tokens.take(',');
            }
        }
        await tokens.take('}');

        if (await tokens.peek() !== '' || !hasPosts || (expectedRows !== undefined && expectedRows !== rows)) {
            throw new SyntaxError('Incomplete AISEO backup');
        }
        if (version === savedRobotsVersion && missingSavedRobots) {
            throw new SyntaxError('Missing saved indexing rules');
        }
    }

    async function* readBatches(file) {
        const encoder = new TextEncoder();
        const prefix = '{"posts":[';
        const suffix = ']}';
        const envelopeBytes = prefix.length + suffix.length;
        let parts = [];
        let bytes = envelopeBytes;

        for await (const post of readRows(file)) {
            const json = JSON.stringify(post);
            const rowBytes = encoder.encode(json).length;
            if (rowBytes + envelopeBytes > maxBatchBytes) {
                throw new RangeError('One backup post exceeds the restore batch size');
            }

            if (parts.length === maxBatchRows || bytes + rowBytes + 1 > maxBatchBytes) {
                yield { json: prefix + parts.join(',') + suffix, count: parts.length };
                parts = [];
                bytes = envelopeBytes;
            }
            if (parts.length) {
                bytes++;
            }
            parts.push(json);
            bytes += rowBytes;
        }

        if (parts.length) {
            yield { json: prefix + parts.join(',') + suffix, count: parts.length };
        }
    }

    window.aiseoBackupReader = { readBatches };
})(window);
