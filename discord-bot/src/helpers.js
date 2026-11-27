/**
 * Split a Discord message into chunks of at most `maxLength` characters,
 * preferring newline boundaries when possible.
 *
 * @param {string} content
 * @param {number} [maxLength=2000]
 * @returns {string[]}
 */
export function splitDiscordMessage(content, maxLength = 2000) {
    const text = String(content ?? '');
    if (text.length <= maxLength) {
        return [text];
    }

    const chunks = [];
    let remaining = text;

    while (remaining.length > maxLength) {
        const slice = remaining.slice(0, maxLength);
        const lastNewline = slice.lastIndexOf('\n');
        const splitAt = lastNewline > Math.floor(maxLength * 0.5) ? lastNewline + 1 : maxLength;

        chunks.push(remaining.slice(0, splitAt).trimEnd());
        remaining = remaining.slice(splitAt).replace(/^\n+/, '');
    }

    if (remaining.length > 0) {
        chunks.push(remaining);
    }

    return chunks;
}

/**
 * Tracks known ticket threads and caches non-ticket thread IDs to avoid
 * redundant backend lookups on every ordinary thread message.
 */
export class ThreadTracker {
    /**
     * @param {number} [nonTicketTtlMs=600000]
     */
    constructor(nonTicketTtlMs = 600_000) {
        this.nonTicketTtlMs = nonTicketTtlMs;
        this.ticketThreads = new Set();
        this.nonTicketThreads = new Map();
    }

    /**
     * @param {string} threadId
     */
    markTicketThread(threadId) {
        if (!threadId) return;
        this.nonTicketThreads.delete(threadId);
        this.ticketThreads.add(threadId);
    }

    /**
     * @param {string} threadId
     * @param {number} [now=Date.now()]
     */
    markNonTicketThread(threadId, now = Date.now()) {
        if (!threadId || this.ticketThreads.has(threadId)) return;
        this.nonTicketThreads.set(threadId, now + this.nonTicketTtlMs);
    }

    /**
     * @param {string} threadId
     * @param {number} [now=Date.now()]
     * @returns {boolean}
     */
    shouldInspectThread(threadId, now = Date.now()) {
        if (!threadId) return false;
        if (this.ticketThreads.has(threadId)) return true;

        const expiresAt = this.nonTicketThreads.get(threadId);
        if (expiresAt === undefined) {
            return true;
        }

        if (expiresAt <= now) {
            this.nonTicketThreads.delete(threadId);
            return true;
        }

        return false;
    }
}

/**
 * Create a per-key debounced runner (e.g., per guild structure sync).
 *
 * @param {(key: string) => Promise<void> | void} taskFn
 * @param {number} [delayMs=3000]
 * @param {(key: string, error: unknown) => void} [onError]
 * @returns {(key: string) => void}
 */
export function createKeyedDebouncer(taskFn, delayMs = 3000, onError = undefined) {
    const timers = new Map();

    return (key) => {
        if (!key) return;

        const existing = timers.get(key);
        if (existing) {
            clearTimeout(existing);
        }

        const timer = setTimeout(async () => {
            timers.delete(key);
            try {
                await taskFn(key);
            } catch (error) {
                if (onError) {
                    onError(key, error);
                }
            }
        }, delayMs);

        timers.set(key, timer);
    };
}
