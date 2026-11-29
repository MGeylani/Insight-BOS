// Counters refreshed by background polling between page visits (sidebar badges).
// A value of null means "use the page prop"; every visit resets them.
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';

export const live = reactive({ notifications_unread: null, chat_unread: null });

let bound = false;
export function bindLive() {
    if (bound) return;
    bound = true;
    router.on('navigate', () => { live.notifications_unread = null; live.chat_unread = null; });
}
