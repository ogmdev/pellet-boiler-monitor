import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['content', 'failure'];
    static values = { interval: Number };

    connect() {
        this.timer = setInterval(() => this.refresh(), 1000 * this.intervalValue);
    }

    disconnect() {
        clearInterval(this.timer);
    }

    async refresh() {
        if (document.hidden) {
            return;
        }
        const content = await this.fetchContent();
        this.failureTarget.hidden = null !== content;
        if (null !== content) {
            this.contentTarget.replaceChildren(...content.childNodes);
        }
    }

    async fetchContent() {
        try {
            const response = await fetch(location.href, { headers: { Accept: 'text/html' } });
            if (response.redirected) {
                location.assign(response.url);

                return null;
            }
            if (!response.ok) {
                return null;
            }
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');

            return page.querySelector('[data-live-target="content"]');
        } catch {
            return null;
        }
    }
}
