import crypto from 'node:crypto';

export class LaravelInternalApiClient {
    /**
     * @param {{ baseUrl: string, secret: string }} options
     */
    constructor({ baseUrl, secret }) {
        this.baseUrl = baseUrl.replace(/\/+$/, '');
        this.secret = secret;
    }

    /**
     * @param {string} method
     * @param {string} path
     * @param {Record<string, unknown>|null} body
     * @param {string|null} idempotencyKey
     * @param {number} [maxRetries=1]
     */
    async request(method, path, body = null, idempotencyKey = null, maxRetries = 1) {
        const rawBody = body === null ? '' : JSON.stringify(body);
        let attempt = 0;

        while (true) {
            const timestamp = Math.floor(Date.now() / 1000).toString();
            const nonce = crypto.randomUUID();
            const signature = crypto
                .createHmac('sha256', this.secret)
                .update(`${timestamp}.${nonce}.${rawBody}`)
                .digest('hex');

            const headers = {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Bot-Timestamp': timestamp,
                'X-Bot-Nonce': nonce,
                'X-Bot-Signature': signature,
            };

            if (idempotencyKey) {
                headers['X-Idempotency-Key'] = idempotencyKey;
            }

            const response = await fetch(`${this.baseUrl}${path}`, {
                method,
                headers,
                body: body === null ? undefined : rawBody,
                signal: AbortSignal.timeout(15_000),
            });

            if (attempt < maxRetries && (response.status === 429 || response.status >= 502)) {
                const retryAfterSec = Number(response.headers.get('retry-after') || 1);
                const delayMs = Math.min(2000, Math.max(200, (Number.isFinite(retryAfterSec) ? retryAfterSec : 1) * 1000));
                attempt++;
                await new Promise((resolve) => setTimeout(resolve, delayMs));
                continue;
            }

            const text = await response.text();
            let data = null;
            try {
                data = text ? JSON.parse(text) : null;
            } catch {
                data = { raw: text };
            }

            if (!response.ok) {
                throw new Error(`Laravel API ${method} ${path} failed (${response.status}): ${JSON.stringify(data)}`);
            }

            return data;
        }
    }

    fetchHealth() {
        return this.request('GET', '/api/internal/bot/health');
    }

    fetchConfig() {
        return this.request('GET', '/api/internal/bot/config');
    }

    sendHeartbeat(payload) {
        return this.request('POST', '/api/internal/bot/heartbeat', payload);
    }

    sendEvent(payload, idempotencyKey = null) {
        return this.request('POST', '/api/internal/discord/events', payload, idempotencyKey);
    }

    syncStructure(payload) {
        return this.request('POST', '/api/internal/discord/structure-sync', payload);
    }

    syncMembers(payload) {
        return this.request('POST', '/api/internal/discord/member-sync', payload);
    }

    moderateMessage(payload) {
        return this.request('POST', '/api/internal/discord/message-moderate', payload);
    }

    askAiFaq(payload) {
        return this.request('POST', '/api/internal/ai/ask', payload);
    }

    sendAiFeedback(payload) {
        return this.request('POST', '/api/internal/ai/feedback', payload);
    }

    createTicket(payload) {
        return this.request('POST', '/api/internal/tickets', payload);
    }

    attachTicketThread(ticketId, payload) {
        return this.request('POST', `/api/internal/tickets/${encodeURIComponent(ticketId)}/thread`, payload);
    }

    replyTicketFromThread(payload) {
        return this.request('POST', '/api/internal/tickets/reply', payload);
    }

    fetchMyTickets(discordUserId) {
        return this.request('GET', `/api/internal/tickets/mine?discord_user_id=${encodeURIComponent(discordUserId)}`);
    }

    webinarCheckin(payload) {
        return this.request('POST', '/api/internal/webinars/checkin', payload);
    }
}
