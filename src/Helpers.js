const config = Object.assign({}, window.shopLocalizer || window.shopExplorerData || {});

export function getNonce() {
	return config.nonce;
}


export function isPro() {
	return config.isPro;
}

export function ran_setup_wizard() {
	return config.ran_setup_wizard;
}

export function getNoticeData() {
	return config.notice_settings;
}


/**
 * Returns the store currency symbol (e.g. "$", "؋", "£") from WP localization.
 * Falls back to the currency code if the symbol is not available.
 */
export function getCurrencySymbol() {
    return config.currencySymbol || config.currency || '$';
}

/**
 * Returns the store currency code (e.g. "USD", "AFN").
 */
export function getCurrencyCode() {
    return config.currency || 'USD';
}

/**
 * Formats a number as a currency string using the store currency symbol.
 * e.g. formatStoreCurrency(177) => "؋177" or "$177.00"
 */
export function formatStoreCurrency(amount) {
    const symbol = getCurrencySymbol();
    const position = config.currencyPosition || 'left';
    const formatted = parseFloat(amount || 0).toFixed(2);

    switch (position) {
        case 'right':            return `${formatted}${symbol}`;
        case 'left_space':       return `${symbol} ${formatted}`;
        case 'right_space':      return `${formatted} ${symbol}`;
        case 'left':
        default:                 return `${symbol}${formatted}`;
    }
}
