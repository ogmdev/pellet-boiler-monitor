import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = { path: String };

    choose({ target: { value: choice } }) {
        const root = document.documentElement;
        const attributes = `; path=${this.pathValue}; samesite=lax${'https:' === location.protocol ? '; secure' : ''}`;
        if ('auto' === choice) {
            delete root.dataset.theme;
            document.cookie = `theme=${attributes}; max-age=0`;
        } else {
            root.dataset.theme = choice;
            document.cookie = `theme=${choice}${attributes}; max-age=31536000`;
        }
    }
}
