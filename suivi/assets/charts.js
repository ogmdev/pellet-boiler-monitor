import { Chart } from 'chart.js';

const tokenTrees = new WeakMap();

const extractTokens = (value) => {
    if ('string' === typeof value) {
        return value.startsWith('--') ? value : undefined;
    }
    if (null === value || 'object' !== typeof value) {
        return undefined;
    }
    const tokens = Object.entries(value)
        .map(([key, child]) => [key, extractTokens(child)])
        .filter(([, token]) => undefined !== token);

    return 0 === tokens.length ? undefined : Object.fromEntries(tokens);
};

const resolveTokens = (tokenTree, target, styles) => {
    for (const [key, token] of Object.entries(tokenTree)) {
        if ('string' === typeof token) {
            target[key] = styles.getPropertyValue(token).trim();
        } else if (null !== target[key] && 'object' === typeof target[key]) {
            resolveTokens(token, target[key], styles);
        }
    }
};

document.addEventListener('chartjs:pre-connect', ({ detail: { config } }) => {
    const tokenTree = extractTokens({ data: config.data, options: config.options });
    if (undefined !== tokenTree) {
        tokenTrees.set(config.data, tokenTree);
        resolveTokens(tokenTree, config, getComputedStyle(document.documentElement));
    }
});

const recolor = () => {
    const styles = getComputedStyle(document.documentElement);
    for (const chart of Object.values(Chart.instances)) {
        const tokenTree = tokenTrees.get(chart.data);
        if (undefined !== tokenTree) {
            resolveTokens(tokenTree, chart.config, styles);
            chart.update();
        }
    }
};

new MutationObserver(recolor).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', recolor);
