import test from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { createKeyedDebouncer, splitDiscordMessage, ThreadTracker } from '../src/helpers.js';
import { LaravelInternalApiClient } from '../src/apiClient.js';

test('splitDiscordMessage splits long content at <= 2000 chars', () => {
    const line = 'a'.repeat(1200);
    const input = `${line}\n${'b'.repeat(1200)}\n${'c'.repeat(500)}`;
    const chunks = splitDiscordMessage(input, 2000);

    assert.equal(chunks.length, 2);
    assert.ok(chunks.every((chunk) => chunk.length <= 2000));
    assert.ok(chunks[0].startsWith('a'.repeat(100)));
    assert.ok(chunks[1].endsWith('c'.repeat(500)));
});

test('ThreadTracker caches non-ticket threads within TTL and overrides when marked as ticket', () => {
    const tracker = new ThreadTracker(1000);
    assert.equal(tracker.shouldInspectThread('t-1', 100), true);

    tracker.markNonTicketThread('t-1', 100);
    assert.equal(tracker.shouldInspectThread('t-1', 500), false);
    assert.equal(tracker.shouldInspectThread('t-1', 1200), true);

    tracker.markNonTicketThread('t-2', 100);
    tracker.markTicketThread('t-2');
    assert.equal(tracker.shouldInspectThread('t-2', 200), true);
});

test('createKeyedDebouncer coalesces rapid calls per guild key', async () => {
    const calls = [];
    const trigger = createKeyedDebouncer(async (guildId) => {
        calls.push(guildId);
    }, 30);

    trigger('guild-a');
    trigger('guild-a');
    trigger('guild-b');

    await new Promise((resolve) => setTimeout(resolve, 80));
    assert.deepEqual(calls.sort(), ['guild-a', 'guild-b']);
});

test('LaravelInternalApiClient retries once on 429 response', async () => {
    let attempts = 0;
    const server = http.createServer((_req, res) => {
        attempts++;
        if (attempts === 1) {
            res.writeHead(429, { 'Content-Type': 'application/json', 'Retry-After': '0' });
            res.end(JSON.stringify({ message: 'Too Many Attempts.' }));
            return;
        }
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ flagged: false }));
    });

    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const address = server.address();

    try {
        const client = new LaravelInternalApiClient({
            baseUrl: `http://127.0.0.1:${address.port}`,
            secret: 'test-secret',
        });
        const res = await client.moderateMessage({ content: 'hello' });
        assert.deepEqual(res, { flagged: false });
        assert.equal(attempts, 2);
    } finally {
        server.close();
    }
});
