/**
 * Polling that slows down when nothing is happening (phase 11, server load):
 * every 4 s while there is activity, then 10 s after 3 quiet polls, then 20 s after 6 more.
 * Back to 4 s at once when a poll brings something new, or on activity() (typing, sending, clicking),
 * or when the tab becomes visible again. Hidden tabs do not poll at all.
 *
 *   const poller = adaptivePoll(async () => (await fetchNew()).length, { steps: [4000, 10000, 20000] });
 *   poller.start(); poller.activity(); poller.stop();
 *
 * The callback returns how many new things it found (0 = quiet).
 */
export function adaptivePoll(fn, { steps = [4000, 10000, 20000], quietPerStep = [3, 6] } = {}) {
    let timer = null;
    let quiet = 0;
    let running = false;
    let stopped = true;

    const delay = () => {
        let used = 0;
        for (let i = 0; i < quietPerStep.length; i++) {
            used += quietPerStep[i];
            if (quiet < used) return steps[i];
        }
        return steps[steps.length - 1];
    };
    const schedule = (ms = delay()) => {
        clearTimeout(timer);
        if (!stopped) timer = setTimeout(tick, ms);
    };
    async function tick() {
        if (stopped) return;
        if (document.hidden) return; // resumes on visibilitychange
        if (running) return schedule();
        running = true;
        try {
            const found = await fn();
            quiet = found > 0 ? 0 : quiet + 1;
        } catch {
            quiet++; // offline: back off too
        }
        running = false;
        schedule();
    }
    const onVisible = () => {
        if (!document.hidden) {
            quiet = 0;
            schedule(0);
        }
    };

    return {
        start() {
            stopped = false;
            quiet = 0;
            document.addEventListener('visibilitychange', onVisible);
            schedule();
        },
        stop() {
            stopped = true;
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', onVisible);
        },
        /** Something happened here (typing, sending, a click): poll at full speed again, now if we were idle. */
        activity() {
            const wasSlow = delay() > steps[0];
            quiet = 0;
            if (wasSlow) schedule(0);
        },
        /** Poll now (after sending a message, say). */
        now() {
            quiet = 0;
            schedule(0);
        },
        get interval() {
            return delay();
        },
    };
}
