/**
 * AISEO Live 20-Check Content Analysis Engine
 *
 * Shared zero-dependency analyzer consumed by both the Gutenberg PluginSidebar
 * and the Classic/Bottom Metabox. Uses DOMParser safely (never innerHTML).
 *
 * @package AISEO
 */
(function (root, factory) {
    'use strict';
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.AISEOLiveAnalyzer = factory();
    }
}(typeof window !== 'undefined' ? window : this, function () {
    'use strict';

    var measureCtx = null;

    function t(str) {
        if (typeof window !== 'undefined' && window.wp && window.wp.i18n && typeof window.wp.i18n.__ === 'function') {
            return window.wp.i18n.__(str, 'seo-wordpress');
        }
        return str;
    }

    var PASSIVE_AUX = {
        'is': true, 'are': true, 'was': true, 'were': true,
        'be': true, 'been': true, 'being': true
    };

    var IRREGULAR_PARTICIPLES = {
        'awoken': true, 'beaten': true, 'become': true, 'begun': true, 'bent': true,
        'bitten': true, 'blown': true, 'broken': true, 'brought': true, 'built': true,
        'burnt': true, 'bought': true, 'caught': true, 'chosen': true, 'come': true,
        'cut': true, 'dealt': true, 'done': true, 'drawn': true, 'driven': true,
        'eaten': true, 'fallen': true, 'fed': true, 'felt': true, 'fought': true,
        'found': true, 'flown': true, 'forgotten': true, 'forgiven': true, 'frozen': true,
        'given': true, 'gone': true, 'grown': true, 'hung': true, 'heard': true,
        'hidden': true, 'hit': true, 'held': true, 'hurt': true, 'kept': true,
        'known': true, 'laid': true, 'led': true, 'left': true, 'lent': true,
        'let': true, 'lost': true, 'made': true, 'meant': true, 'met': true,
        'paid': true, 'put': true, 'read': true, 'ridden': true, 'rung': true,
        'risen': true, 'run': true, 'said': true, 'seen': true, 'sold': true,
        'sent': true, 'set': true, 'shaken': true, 'shown': true, 'shut': true,
        'sung': true, 'sat': true, 'slept': true, 'spoken': true, 'spent': true,
        'stood': true, 'stolen': true, 'struck': true, 'sworn': true, 'swept': true,
        'taken': true, 'taught': true, 'torn': true, 'told': true, 'thought': true,
        'thrown': true, 'understood': true, 'woken': true, 'worn': true, 'won': true,
        'written': true
    };

    var TRANSITION_WORDS = [
        'however', 'therefore', 'furthermore', 'moreover', 'consequently',
        'nevertheless', 'additionally', 'meanwhile', 'similarly', 'likewise',
        'instead', 'otherwise', 'subsequently', 'accordingly', 'hence',
        'thus', 'also', 'besides', 'indeed', 'finally', 'first', 'second',
        'third', 'next', 'then', 'still', 'yet', 'although', 'though',
        'because', 'since', 'while', 'whereas', 'unless', 'until',
        'for example', 'for instance', 'in addition', 'in fact', 'in contrast',
        'on the other hand', 'as a result', 'in conclusion', 'in summary',
        'above all', 'after all', 'even though', 'not only', 'such as'
    ];

    function getMeasureContext() {
        if (measureCtx !== null) {
            return measureCtx;
        }
        try {
            if (typeof document !== 'undefined' && document.createElement) {
                var canvas = document.createElement('canvas');
                if (canvas && canvas.getContext) {
                    measureCtx = canvas.getContext('2d') || false;
                    return measureCtx;
                }
            }
        } catch (ignore) {
            /* Canvas unavailable. */
        }
        measureCtx = false;
        return false;
    }

    /**
     * Measure rendered pixel width of a string using Canvas 2D with fallback.
     *
     * @param {string} text Text to measure.
     * @param {string} font CSS font string.
     * @return {number} Rounded pixel width.
     */
    function measureTextPx(text, font) {
        var str = String(text || '');
        if (!str) {
            return 0;
        }
        var ctx = getMeasureContext();
        if (ctx) {
            ctx.font = font || '20px Arial, sans-serif';
            return Math.round(ctx.measureText(str).width);
        }
        var isLarge = String(font || '').indexOf('20px') !== -1;
        return Math.round(str.length * (isLarge ? 9.0 : 6.0));
    }

    function parseHtmlDocument(html) {
        var raw = String(html || '');
        if (typeof DOMParser !== 'undefined') {
            try {
                return new DOMParser().parseFromString(raw, 'text/html');
            } catch (ignore) {
                /* Fall through. */
            }
        }
        return null;
    }

    function stripTagsFallback(html) {
        return String(html || '')
            .replace(/<script[\s\S]*?<\/script>/gi, ' ')
            .replace(/<style[\s\S]*?<\/style>/gi, ' ')
            .replace(/<[^>]+>/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function extractWords(text) {
        var cleaned = String(text || '').trim();
        if (!cleaned) {
            return [];
        }
        var matches = cleaned.match(/[A-Za-z0-9\u00C0-\u024F']+/g);
        return matches || [];
    }

    function countSyllables(word) {
        var clean = String(word || '').toLowerCase().replace(/[^a-z]/g, '');
        if (!clean) {
            return 0;
        }
        if (clean.length <= 3) {
            return 1;
        }
        clean = clean.replace(/(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '');
        clean = clean.replace(/^y/, '');
        var groups = clean.match(/[aeiouy]{1,2}/g);
        return Math.max(1, groups ? groups.length : 1);
    }

    function calculateFlesch(words, sentences) {
        if (!words.length || !sentences.length) {
            return 0;
        }
        var syllables = 0;
        for (var i = 0; i < words.length; i++) {
            syllables += countSyllables(words[i]);
        }
        var score = 206.835 - 1.015 * (words.length / sentences.length) - 84.6 * (syllables / words.length);
        return Math.round(Math.max(0, Math.min(100, score)) * 10) / 10;
    }

    function extractSentences(text) {
        var raw = String(text || '').replace(/\s+/g, ' ').trim();
        if (!raw) {
            return [];
        }
        return raw.split(/[.!?]+/).map(function (s) {
            return s.trim();
        }).filter(function (s) {
            return extractWords(s).length > 0;
        });
    }

    function isPassiveSentence(sentence) {
        var tokens = String(sentence || '').toLowerCase().match(/[a-z]+/g) || [];
        for (var i = 0; i < tokens.length - 1; i++) {
            if (!PASSIVE_AUX[tokens[i]]) {
                continue;
            }
            for (var j = i + 1; j <= Math.min(tokens.length - 1, i + 3); j++) {
                var w = tokens[j];
                if (w.length > 3 && (w.slice(-2) === 'ed' || IRREGULAR_PARTICIPLES[w])) {
                    return true;
                }
            }
        }
        return false;
    }

    function hasTransitionWord(sentence) {
        var lower = ' ' + String(sentence || '').toLowerCase().replace(/[^a-z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim() + ' ';
        for (var i = 0; i < TRANSITION_WORDS.length; i++) {
            if (lower.indexOf(' ' + TRANSITION_WORDS[i] + ' ') !== -1) {
                return true;
            }
        }
        return false;
    }

    function countOccurrences(haystack, needle) {
        if (!haystack || !needle) {
            return 0;
        }
        var count = 0;
        var pos = 0;
        while ((pos = haystack.indexOf(needle, pos)) !== -1) {
            count++;
            pos += needle.length;
        }
        return count;
    }

    function normalizeSlug(slug) {
        return String(slug || '').toLowerCase().replace(/^https?:\/\/[^/]+/i, '').replace(/[?#].*$/, '').replace(/^\/+|\/+$/g, '');
    }

    function extractHost(url) {
        try {
            if (typeof URL !== 'undefined' && url) {
                return new URL(url).hostname.toLowerCase();
            }
        } catch (ignore) {
            /* Fallback regex. */
        }
        var m = String(url || '').match(/^https?:\/\/([^/:?#]+)/i);
        return m ? m[1].toLowerCase() : '';
    }

    function legacyStatusFrom(status) {
        if (status === 'pass') {
            return 'good';
        }
        if (status === 'fail') {
            return 'poor';
        }
        return 'warning';
    }

    function makeCheck(id, group, label, status, score, message, weight) {
        return {
            id: id,
            group: group,
            label: t(label),
            status: status,
            legacyStatus: legacyStatusFrom(status),
            score: Math.round(Math.max(0, Math.min(100, score))),
            message: message,
            weight: weight
        };
    }

    function parseSecondaryKeywords(raw, primaryLower) {
        var list = [];
        if (Array.isArray(raw)) {
            list = raw;
        } else if (typeof raw === 'string' && raw.trim() !== '') {
            list = raw.split(/[\n,]+/);
        }
        var out = [];
        var seen = {};
        for (var i = 0; i < list.length; i++) {
            var item = String(list[i] || '').trim();
            var low = item.toLowerCase();
            if (!item || (primaryLower && low === primaryLower) || seen[low]) {
                continue;
            }
            seen[low] = true;
            out.push(item);
            if (out.length >= 4) {
                break;
            }
        }
        return out;
    }

    /**
     * Run all 20 content analysis checks.
     *
     * @param {Object} input Analysis payload.
     * @return {Object} Structured analysis result.
     */
    function analyze(input) {
        var cfg = input || {};
        var postTitle = String(cfg.title || '').trim();
        var metaTitle = String(cfg.metaTitle || '').trim();
        var effectiveTitle = metaTitle || postTitle;
        var metaDescription = String(cfg.metaDescription || '').trim();
        var focusKeyword = String(cfg.focusKeyword || '').trim();
        var focusLower = focusKeyword.toLowerCase();
        var secondaryKeywords = parseSecondaryKeywords(cfg.secondaryKeywords, focusLower);
        var slugRaw = normalizeSlug(cfg.slug || '');
        var contentHtml = String(cfg.contentHtml || '');
        var siteUrl = String(cfg.siteUrl || (typeof window !== 'undefined' && window.location ? window.location.origin : ''));
        var siteHost = extractHost(siteUrl);

        // Parse content HTML safely with DOMParser.
        var doc = parseHtmlDocument(contentHtml);
        var plainText = '';
        var paragraphs = [];
        var headings = [];
        var anchors = [];
        var images = [];
        var subheadingLongSections = 0;

        if (doc && doc.body) {
            // Clone-free extraction: ignore script/style text.
            var clone = doc.body.cloneNode(true);
            var removable = clone.querySelectorAll('script, style');
            for (var r = 0; r < removable.length; r++) {
                if (removable[r].parentNode) {
                    removable[r].parentNode.removeChild(removable[r]);
                }
            }
            plainText = (clone.textContent || '').replace(/\s+/g, ' ').trim();

            var pNodes = clone.querySelectorAll('p');
            for (var p = 0; p < pNodes.length; p++) {
                var pText = (pNodes[p].textContent || '').replace(/\s+/g, ' ').trim();
                if (pText) {
                    paragraphs.push(pText);
                }
            }
            if (!paragraphs.length && plainText) {
                paragraphs = plainText.split(/\n\s*\n/).map(function (s) { return s.trim(); }).filter(Boolean);
            }

            var hNodes = clone.querySelectorAll('h2, h3');
            for (var h = 0; h < hNodes.length; h++) {
                var hText = (hNodes[h].textContent || '').replace(/\s+/g, ' ').trim();
                if (hText) {
                    headings.push(hText);
                }
            }

            var aNodes = clone.querySelectorAll('a[href]');
            for (var a = 0; a < aNodes.length; a++) {
                anchors.push(String(aNodes[a].getAttribute('href') || '').trim());
            }

            var imgNodes = clone.querySelectorAll('img');
            for (var im = 0; im < imgNodes.length; im++) {
                images.push({
                    alt: String(imgNodes[im].getAttribute('alt') || '')
                });
            }

            // Subheading distribution: count words between H2/H3 boundaries.
            var sectionWords = 0;
            var children = clone.children;
            if (children && children.length) {
                for (var c = 0; c < children.length; c++) {
                    var tag = (children[c].tagName || '').toUpperCase();
                    if (tag === 'H2' || tag === 'H3') {
                        if (sectionWords > 300) {
                            subheadingLongSections++;
                        }
                        sectionWords = 0;
                    } else {
                        sectionWords += extractWords(children[c].textContent || '').length;
                    }
                }
                if (sectionWords > 300) {
                    subheadingLongSections++;
                }
            }
        } else {
            plainText = stripTagsFallback(contentHtml);
            paragraphs = plainText ? plainText.split(/\n\s*\n/).filter(Boolean) : [];
            var hMatches = contentHtml.match(/<h[23][^>]*>[\s\S]*?<\/h[23]>/gi) || [];
            for (var hm = 0; hm < hMatches.length; hm++) {
                headings.push(stripTagsFallback(hMatches[hm]));
            }
            var aRe = /<a[^>]+href=["']([^"']+)["'][^>]*>/gi;
            var aMatch;
            while ((aMatch = aRe.exec(contentHtml)) !== null) {
                anchors.push(aMatch[1]);
            }
            var imgRe = /<img\b([^>]*)>/gi;
            var imgMatch;
            while ((imgMatch = imgRe.exec(contentHtml)) !== null) {
                var altM = imgMatch[1].match(/\balt=["']([^"']*)["']/i);
                images.push({ alt: altM ? altM[1] : '' });
            }
            var rawSections = contentHtml.split(/<h[23][^>]*>[\s\S]*?<\/h[23]>/i);
            for (var rs = 0; rs < rawSections.length; rs++) {
                if (extractWords(stripTagsFallback(rawSections[rs])).length > 300) {
                    subheadingLongSections++;
                }
            }
        }

        var words = extractWords(plainText);
        var wordCount = words.length;
        var readingMinutes = Math.max(1, Math.ceil(wordCount / 200));
        var sentences = extractSentences(plainText);
        var plainLower = plainText.toLowerCase();
        var titleLower = effectiveTitle.toLowerCase();
        var descLower = metaDescription.toLowerCase();

        var titleChars = effectiveTitle.length;
        var titlePx = measureTextPx(effectiveTitle, '20px Arial, sans-serif');
        var descChars = metaDescription.length;
        var descPx = measureTextPx(metaDescription, '14px Arial, sans-serif');

        var checks = [];

        // 1. SEO Title length (chars + pixel width)
        if (titleChars === 0) {
            checks.push(makeCheck('title_length', 'basic', 'SEO Title Length', 'fail', 0, 'SEO title is empty. Aim for 30–60 characters (max 580px).', 6));
        } else if (titleChars >= 30 && titleChars <= 60 && titlePx <= 580) {
            checks.push(makeCheck('title_length', 'basic', 'SEO Title Length', 'pass', 100, 'SEO title length is optimal (' + titleChars + ' chars, ' + titlePx + 'px).', 6));
        } else if (titleChars > 60 || titlePx > 580) {
            checks.push(makeCheck('title_length', 'basic', 'SEO Title Length', 'warn', 60, 'SEO title may truncate in search results (' + titleChars + ' chars, ' + titlePx + 'px; aim for 30–60 chars / <= 580px).', 6));
        } else {
            checks.push(makeCheck('title_length', 'basic', 'SEO Title Length', 'warn', 65, 'SEO title is short (' + titleChars + ' chars, ' + titlePx + 'px; aim for 30–60 chars).', 6));
        }

        // 2. Meta Description length (chars + pixel width)
        if (descChars === 0) {
            checks.push(makeCheck('description_length', 'basic', 'Meta Description Length', 'fail', 0, 'No meta description set. Aim for 120–160 characters (max 920px).', 6));
        } else if (descChars >= 120 && descChars <= 160 && descPx <= 920) {
            checks.push(makeCheck('description_length', 'basic', 'Meta Description Length', 'pass', 100, 'Meta description length is optimal (' + descChars + ' chars, ' + descPx + 'px).', 6));
        } else if (descChars > 160 || descPx > 920) {
            checks.push(makeCheck('description_length', 'basic', 'Meta Description Length', 'warn', 60, 'Meta description may truncate (' + descChars + ' chars, ' + descPx + 'px; aim for 120–160 chars / <= 920px).', 6));
        } else {
            checks.push(makeCheck('description_length', 'basic', 'Meta Description Length', 'warn', 65, 'Meta description is short (' + descChars + ' chars, ' + descPx + 'px; aim for 120–160 chars).', 6));
        }

        // 3. Focus keyword in SEO Title (+ near beginning)
        if (!focusLower) {
            checks.push(makeCheck('keyword_in_title', 'basic', 'Keyword in SEO Title', 'warn', 40, 'Set a focus keyword to check title optimization.', 7));
        } else {
            var kwPos = titleLower.indexOf(focusLower);
            if (kwPos !== -1) {
                var nearStart = kwPos <= Math.max(15, Math.floor(effectiveTitle.length * 0.4));
                checks.push(makeCheck(
                    'keyword_in_title',
                    'basic',
                    'Keyword in SEO Title',
                    'pass',
                    100,
                    nearStart
                        ? 'Focus keyword appears near the beginning of the SEO title.'
                        : 'Focus keyword appears in the SEO title. Moving it closer to the start can help.',
                    7
                ));
            } else {
                checks.push(makeCheck('keyword_in_title', 'basic', 'Keyword in SEO Title', 'fail', 0, 'Focus keyword does not appear in the SEO title.', 7));
            }
        }

        // 4. Focus keyword in Meta Description
        if (!focusLower) {
            checks.push(makeCheck('keyword_in_description', 'basic', 'Keyword in Meta Description', 'warn', 40, 'Set a focus keyword to check your meta description.', 5));
        } else if (!descLower) {
            checks.push(makeCheck('keyword_in_description', 'basic', 'Keyword in Meta Description', 'fail', 0, 'Add a meta description that includes your focus keyword.', 5));
        } else if (descLower.indexOf(focusLower) !== -1) {
            checks.push(makeCheck('keyword_in_description', 'basic', 'Keyword in Meta Description', 'pass', 100, 'Focus keyword appears in the meta description.', 5));
        } else {
            checks.push(makeCheck('keyword_in_description', 'basic', 'Keyword in Meta Description', 'fail', 0, 'Focus keyword is missing from the meta description.', 5));
        }

        // 5. Focus keyword in URL slug
        var kwSlug = focusLower.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        if (!focusLower) {
            checks.push(makeCheck('keyword_in_slug', 'basic', 'Keyword in URL', 'warn', 50, 'Set a focus keyword to check the URL slug.', 4));
        } else if (!slugRaw) {
            checks.push(makeCheck('keyword_in_slug', 'basic', 'Keyword in URL', 'warn', 50, 'Save a draft to generate a URL slug and check keyword placement.', 4));
        } else if (slugRaw.indexOf(kwSlug) !== -1 || slugRaw.indexOf(focusLower) !== -1) {
            checks.push(makeCheck('keyword_in_slug', 'basic', 'Keyword in URL', 'pass', 100, 'Focus keyword appears in the URL slug.', 4));
        } else {
            checks.push(makeCheck('keyword_in_slug', 'basic', 'Keyword in URL', 'warn', 40, 'Focus keyword does not appear in the URL slug.', 4));
        }

        // 6. Focus keyword in first paragraph / first 150 words
        var introText = (paragraphs.length ? paragraphs[0] + ' ' : '') + words.slice(0, 150).join(' ');
        if (!focusLower) {
            checks.push(makeCheck('keyword_in_intro', 'basic', 'Keyword in Introduction', 'warn', 40, 'Set a focus keyword to check the opening paragraph.', 6));
        } else if (!wordCount) {
            checks.push(makeCheck('keyword_in_intro', 'basic', 'Keyword in Introduction', 'fail', 0, 'Add content with your focus keyword in the opening paragraph.', 6));
        } else if (introText.toLowerCase().indexOf(focusLower) !== -1) {
            checks.push(makeCheck('keyword_in_intro', 'basic', 'Keyword in Introduction', 'pass', 100, 'Focus keyword appears in the first paragraph / first 150 words.', 6));
        } else {
            checks.push(makeCheck('keyword_in_intro', 'basic', 'Keyword in Introduction', 'warn', 40, 'Focus keyword is missing from the opening 150 words.', 6));
        }

        // 7. Focus keyword in H2/H3 subheadings
        if (!focusLower) {
            checks.push(makeCheck('keyword_in_headings', 'basic', 'Keyword in Subheadings', 'warn', 50, 'Set a focus keyword to check H2/H3 subheadings.', 5));
        } else if (!headings.length) {
            checks.push(makeCheck('keyword_in_headings', 'basic', 'Keyword in Subheadings', 'warn', 40, 'No H2/H3 subheadings found. Add headings to structure your content.', 5));
        } else {
            var kwInHeading = false;
            for (var hi = 0; hi < headings.length; hi++) {
                if (headings[hi].toLowerCase().indexOf(focusLower) !== -1) {
                    kwInHeading = true;
                    break;
                }
            }
            if (kwInHeading) {
                checks.push(makeCheck('keyword_in_headings', 'basic', 'Keyword in Subheadings', 'pass', 100, 'Focus keyword found in H2/H3 subheadings (' + headings.length + ' subheading(s)).', 5));
            } else {
                checks.push(makeCheck('keyword_in_headings', 'basic', 'Keyword in Subheadings', 'warn', 45, 'Focus keyword not found in any of the ' + headings.length + ' H2/H3 subheading(s).', 5));
            }
        }

        // 8. Focus keyword density (0.5% - 2.5% + exact count)
        var kwMatches = focusLower ? countOccurrences(plainLower, focusLower) : 0;
        var kwWords = focusLower ? Math.max(1, extractWords(focusLower).length) : 1;
        var density = wordCount > 0 ? Math.round(((kwMatches * kwWords) / wordCount) * 10000) / 100 : 0;
        if (!focusLower) {
            checks.push(makeCheck('keyword_density', 'basic', 'Keyword Density', 'warn', 40, 'Set a focus keyword to measure keyword density.', 7));
        } else if (!wordCount) {
            checks.push(makeCheck('keyword_density', 'basic', 'Keyword Density', 'fail', 0, 'No content to measure keyword density.', 7));
        } else if (density >= 0.5 && density <= 2.5) {
            checks.push(makeCheck('keyword_density', 'basic', 'Keyword Density', 'pass', 100, 'Keyword density is optimal (' + density.toFixed(2) + '%, ' + kwMatches + ' match(es)).', 7));
        } else if (density < 0.5) {
            var lowScore = kwMatches > 0 ? 55 : 10;
            checks.push(makeCheck('keyword_density', 'basic', 'Keyword Density', kwMatches > 0 ? 'warn' : 'fail', lowScore, 'Keyword density is low (' + density.toFixed(2) + '%, ' + kwMatches + ' match(es); aim for 0.5%–2.5%).', 7));
        } else {
            checks.push(makeCheck('keyword_density', 'basic', 'Keyword Density', 'warn', Math.max(20, 100 - (density - 2.5) * 20), 'Keyword density is high (' + density.toFixed(2) + '%, ' + kwMatches + ' match(es)). Avoid keyword stuffing.', 7));
        }

        // 9. Focus keyword in image alt text (placed in links_media bucket)
        var imgTotal = images.length;
        var imgWithAlt = 0;
        var kwInAlt = false;
        for (var ii = 0; ii < images.length; ii++) {
            var altClean = images[ii].alt.trim();
            if (altClean.length > 0) {
                imgWithAlt++;
                if (focusLower && altClean.toLowerCase().indexOf(focusLower) !== -1) {
                    kwInAlt = true;
                }
            }
        }
        if (!focusLower) {
            checks.push(makeCheck('keyword_in_image_alt', 'links_media', 'Keyword in Image Alt', 'warn', 60, 'Set a focus keyword to check image alt text.', 3));
        } else if (imgTotal === 0) {
            checks.push(makeCheck('keyword_in_image_alt', 'links_media', 'Keyword in Image Alt', 'warn', 50, 'Add an image with alt text containing your focus keyword.', 3));
        } else if (kwInAlt) {
            checks.push(makeCheck('keyword_in_image_alt', 'links_media', 'Keyword in Image Alt', 'pass', 100, 'Focus keyword appears in image alt text.', 3));
        } else {
            checks.push(makeCheck('keyword_in_image_alt', 'links_media', 'Keyword in Image Alt', 'warn', 50, 'Focus keyword is not present in any image alt attribute.', 3));
        }

        // 10. Focus keyword uniqueness across published posts (server-assisted)
        var dupCount = (typeof cfg.duplicateKeywordCount === 'number' && !isNaN(cfg.duplicateKeywordCount))
            ? cfg.duplicateKeywordCount
            : null;
        var dupTitle = String(cfg.duplicatePostTitle || '').trim();
        if (!focusLower) {
            checks.push(makeCheck('keyword_uniqueness', 'basic', t('Focus Keyword Uniqueness'), 'warn', 50, t('Set a focus keyword to check uniqueness across your site.'), 3));
        } else if (dupCount === null) {
            checks.push(makeCheck('keyword_uniqueness', 'basic', t('Focus Keyword Uniqueness'), 'warn', 70, t('Checking focus keyword uniqueness across published posts…'), 0));
        } else if (dupCount === 0) {
            checks.push(makeCheck('keyword_uniqueness', 'basic', t('Focus Keyword Uniqueness'), 'pass', 100, t('Focus keyword is unique across your published posts.'), 3));
        } else {
            var dupMsg = dupTitle
                ? t('Focus keyword is already used by ') + dupCount + t(' other published post(s) (e.g. "') + dupTitle + '"). ' + t('Consider targeting a distinct phrase.')
                : t('Focus keyword is already used by ') + dupCount + t(' other published post(s). Consider targeting a distinct phrase.');
            checks.push(makeCheck('keyword_uniqueness', 'basic', t('Focus Keyword Uniqueness'), 'warn', 45, dupMsg, 3));
        }

        // Secondary / additional keywords presence (NEVER appends primary keyword to haystack)
        var secHaystack = (effectiveTitle + ' ' + plainText).toLowerCase();
        if (!secondaryKeywords.length) {
            checks.push(makeCheck('secondary_keywords', 'basic', 'Secondary Keywords', 'pass', 100, 'No secondary keywords configured (optional).', 3));
        } else {
            var missingSec = [];
            for (var sk = 0; sk < secondaryKeywords.length; sk++) {
                if (secHaystack.indexOf(secondaryKeywords[sk].toLowerCase()) === -1) {
                    missingSec.push(secondaryKeywords[sk]);
                }
            }
            if (!missingSec.length) {
                checks.push(makeCheck('secondary_keywords', 'basic', 'Secondary Keywords', 'pass', 100, 'All ' + secondaryKeywords.length + ' secondary keyword(s) appear in your content.', 3));
            } else {
                var foundRatio = (secondaryKeywords.length - missingSec.length) / secondaryKeywords.length;
                checks.push(makeCheck('secondary_keywords', 'basic', 'Secondary Keywords', 'warn', Math.round(40 + foundRatio * 60), 'Missing secondary keyword(s): ' + missingSec.join(', ') + '.', 3));
            }
        }

        // 11. Word count + estimated reading time
        if (wordCount >= 300) {
            checks.push(makeCheck('word_count', 'readability', 'Content Length', 'pass', 100, wordCount + ' words (~' + readingMinutes + ' min read). Good depth for search engines.', 8));
        } else if (wordCount >= 150) {
            checks.push(makeCheck('word_count', 'readability', 'Content Length', 'warn', 65, wordCount + ' words (~' + readingMinutes + ' min read). Aim for at least 300 words.', 8));
        } else {
            checks.push(makeCheck('word_count', 'readability', 'Content Length', 'fail', Math.round((wordCount / 150) * 50), wordCount + ' words (~' + readingMinutes + ' min read). Content is thin; aim for 300+ words.', 8));
        }

        // 12 & 13. Internal and External links
        var internalCount = 0;
        var externalCount = 0;
        for (var ai = 0; ai < anchors.length; ai++) {
            var href = anchors[ai];
            if (!href || href.charAt(0) === '#' || /^mailto:|^tel:|^javascript:/i.test(href)) {
                continue;
            }
            if (href.charAt(0) === '/' && href.charAt(1) !== '/') {
                internalCount++;
            } else if (/^https?:\/\//i.test(href)) {
                var linkHost = extractHost(href);
                if (siteHost && linkHost === siteHost) {
                    internalCount++;
                } else {
                    externalCount++;
                }
            }
        }

        if (internalCount >= 2) {
            checks.push(makeCheck('internal_links', 'links_media', 'Internal Links', 'pass', 100, internalCount + ' internal link(s) found.', 5));
        } else if (internalCount === 1) {
            checks.push(makeCheck('internal_links', 'links_media', 'Internal Links', 'warn', 70, '1 internal link found. Add at least 2 links to related pages.', 5));
        } else {
            checks.push(makeCheck('internal_links', 'links_media', 'Internal Links', 'fail', 25, 'No internal links found. Link to related content on your site.', 5));
        }

        if (externalCount >= 1) {
            checks.push(makeCheck('external_links', 'links_media', 'Outbound Links', 'pass', 100, externalCount + ' external link(s) found.', 3));
        } else {
            checks.push(makeCheck('external_links', 'links_media', 'Outbound Links', 'warn', 65, 'No outbound links found. Consider citing 1–2 authoritative sources.', 3));
        }

        // 14. Images present + non-empty alt attributes
        if (imgTotal === 0) {
            checks.push(makeCheck('images_alt', 'links_media', 'Images & Alt Text', 'warn', 65, 'No images found. Add relevant visuals with descriptive alt text.', 4));
        } else if (imgWithAlt === imgTotal) {
            checks.push(makeCheck('images_alt', 'links_media', 'Images & Alt Text', 'pass', 100, 'All ' + imgTotal + ' image(s) have non-empty alt text.', 4));
        } else {
            var altPct = imgWithAlt / imgTotal;
            checks.push(makeCheck('images_alt', 'links_media', 'Images & Alt Text', altPct >= 0.5 ? 'warn' : 'fail', Math.round(altPct * 90), imgWithAlt + ' of ' + imgTotal + ' image(s) have non-empty alt text.', 4));
        }

        // 15. URL slug length (<= 75 chars)
        if (!slugRaw) {
            checks.push(makeCheck('url_length', 'basic', 'URL Length', 'pass', 100, 'URL slug will be generated when saved (keep under 75 characters).', 3));
        } else if (slugRaw.length <= 75) {
            checks.push(makeCheck('url_length', 'basic', 'URL Length', 'pass', 100, 'URL slug length is clean (' + slugRaw.length + ' chars; <= 75 recommended).', 3));
        } else {
            checks.push(makeCheck('url_length', 'basic', 'URL Length', 'warn', 55, 'URL slug is long (' + slugRaw.length + ' chars). Keep slugs concise (<= 75 chars).', 3));
        }

        // 16. Flesch Reading Ease
        var flesch = calculateFlesch(words, sentences);
        if (!wordCount) {
            checks.push(makeCheck('flesch_ease', 'readability', 'Flesch Reading Ease', 'warn', 50, 'Write content to calculate Flesch Reading Ease.', 7));
        } else if (flesch >= 60) {
            checks.push(makeCheck('flesch_ease', 'readability', 'Flesch Reading Ease', 'pass', 100, 'Easy to read (Flesch score: ' + flesch + '; 60+ recommended).', 7));
        } else if (flesch >= 50) {
            checks.push(makeCheck('flesch_ease', 'readability', 'Flesch Reading Ease', 'warn', 75, 'Fairly readable (Flesch score: ' + flesch + '). Try slightly shorter sentences.', 7));
        } else {
            checks.push(makeCheck('flesch_ease', 'readability', 'Flesch Reading Ease', 'fail', Math.max(20, flesch), 'Difficult to read (Flesch score: ' + flesch + '). Simplify wording and break up sentences.', 7));
        }

        // 17. Paragraph length (flag > 150 words)
        var longParagraphs = 0;
        var maxParaWords = 0;
        for (var pi = 0; pi < paragraphs.length; pi++) {
            var pw = extractWords(paragraphs[pi]).length;
            if (pw > maxParaWords) {
                maxParaWords = pw;
            }
            if (pw > 150) {
                longParagraphs++;
            }
        }
        if (!paragraphs.length) {
            checks.push(makeCheck('paragraph_length', 'readability', 'Paragraph Length', 'warn', 50, 'No paragraphs detected yet.', 4));
        } else if (longParagraphs === 0) {
            checks.push(makeCheck('paragraph_length', 'readability', 'Paragraph Length', 'pass', 100, 'All ' + paragraphs.length + ' paragraph(s) are under 150 words.', 4));
        } else {
            checks.push(makeCheck('paragraph_length', 'readability', 'Paragraph Length', 'warn', Math.max(30, 90 - longParagraphs * 20), longParagraphs + ' paragraph(s) exceed 150 words (longest: ' + maxParaWords + ' words). Break them up.', 4));
        }

        // 18. Sentence length (flag >25% sentences exceeding 20 words)
        var longSentences = 0;
        for (var si = 0; si < sentences.length; si++) {
            if (extractWords(sentences[si]).length > 20) {
                longSentences++;
            }
        }
        var longSentencePct = sentences.length ? Math.round((longSentences / sentences.length) * 1000) / 10 : 0;
        if (!sentences.length) {
            checks.push(makeCheck('sentence_length', 'readability', 'Sentence Length', 'warn', 50, 'No sentences detected yet.', 4));
        } else if (longSentencePct <= 25) {
            checks.push(makeCheck('sentence_length', 'readability', 'Sentence Length', 'pass', 100, longSentencePct + '% of sentences exceed 20 words (<= 25% target).', 4));
        } else {
            checks.push(makeCheck('sentence_length', 'readability', 'Sentence Length', 'warn', Math.max(25, 100 - longSentencePct), longSentencePct + '% of sentences exceed 20 words (aim for <= 25%).', 4));
        }

        // 19. Passive voice ratio (< 10% target)
        var passiveCount = 0;
        for (var pvi = 0; pvi < sentences.length; pvi++) {
            if (isPassiveSentence(sentences[pvi])) {
                passiveCount++;
            }
        }
        var passivePct = sentences.length ? Math.round((passiveCount / sentences.length) * 1000) / 10 : 0;
        if (!sentences.length) {
            checks.push(makeCheck('passive_voice', 'readability', 'Passive Voice', 'pass', 100, 'No passive voice issues detected yet.', 3));
        } else if (passivePct < 10) {
            checks.push(makeCheck('passive_voice', 'readability', 'Passive Voice', 'pass', 100, 'Passive voice is ' + passivePct + '% (< 10% target).', 3));
        } else if (passivePct <= 15) {
            checks.push(makeCheck('passive_voice', 'readability', 'Passive Voice', 'warn', 70, 'Passive voice is ' + passivePct + '% (aim for < 10%). Use more active verbs.', 3));
        } else {
            checks.push(makeCheck('passive_voice', 'readability', 'Passive Voice', 'fail', Math.max(25, 100 - passivePct * 2), 'Passive voice is ' + passivePct + '% (aim for < 10%). Rewrite passive clauses.', 3));
        }

        // 20. Transition words ratio (>= 30% target) + Subheading distribution (> 300 words/section)
        var transitionCount = 0;
        for (var ti = 0; ti < sentences.length; ti++) {
            if (hasTransitionWord(sentences[ti])) {
                transitionCount++;
            }
        }
        var transitionPct = sentences.length ? Math.round((transitionCount / sentences.length) * 1000) / 10 : 0;
        if (!sentences.length) {
            checks.push(makeCheck('transition_and_subheadings', 'readability', 'Transitions & Subheadings', 'warn', 50, 'Write content to check transition words and subheading spacing.', 3));
        } else {
            var transitionOk = transitionPct >= 30;
            var subheadingOk = subheadingLongSections === 0;
            var tsStatus = (transitionOk && subheadingOk) ? 'pass' : ((!transitionOk && !subheadingOk) ? 'fail' : 'warn');
            var tsScore = (transitionOk ? 50 : Math.min(45, Math.round((transitionPct / 30) * 50))) + (subheadingOk ? 50 : Math.max(10, 50 - subheadingLongSections * 20));
            var tsParts = [
                'Transition words: ' + transitionPct + '% (' + (transitionOk ? '>= 30% target met' : 'aim for >= 30%') + ')'
            ];
            if (subheadingOk) {
                tsParts.push('subheading spacing is balanced');
            } else {
                tsParts.push(subheadingLongSections + ' section(s) exceed 300 words without an H2/H3');
            }
            checks.push(makeCheck('transition_and_subheadings', 'readability', 'Transitions & Subheadings', tsStatus, tsScore, tsParts.join('; ') + '.', 3));
        }

        // Group checks & compute weighted score
        var groups = { basic: [], links_media: [], readability: [] };
        var counts = { pass: 0, warn: 0, fail: 0 };
        var weightedSum = 0;
        var weightTotal = 0;

        for (var ci = 0; ci < checks.length; ci++) {
            var chk = checks[ci];
            if (groups[chk.group]) {
                groups[chk.group].push(chk);
            }
            counts[chk.status] = (counts[chk.status] || 0) + 1;
            weightedSum += chk.score * chk.weight;
            weightTotal += chk.weight;
        }

        var overallScore = weightTotal > 0 ? Math.round(weightedSum / weightTotal) : 0;
        var grade = overallScore >= 80 ? 'good' : (overallScore >= 50 ? 'ok' : 'poor');

        return {
            score: overallScore,
            grade: grade,
            counts: counts,
            groups: groups,
            checks: checks,
            stats: {
                words: wordCount,
                readingMinutes: readingMinutes,
                titleChars: titleChars,
                titlePx: titlePx,
                descChars: descChars,
                descPx: descPx,
                flesch: flesch,
                passivePct: passivePct,
                transitionPct: transitionPct,
                subheadingLongSections: subheadingLongSections,
                internalLinks: internalCount,
                externalLinks: externalCount,
                imagesTotal: imgTotal,
                imagesWithAlt: imgWithAlt,
                keywordDensity: density,
                keywordMatches: kwMatches
            }
        };
    }

    return {
        version: '1.0.0',
        analyze: analyze,
        measureTextPx: measureTextPx
    };
}));
