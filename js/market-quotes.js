(function attachMarketQuotes(root) {
  function ammoSalePayout(ammo) {
    const quantity = Math.max(0, Math.floor(Number(ammo) || 0));
    return Math.floor(quantity / 2);
  }

  const quotes = Object.freeze({ ammoSalePayout });
  root.NaveStarMarketQuotes = quotes;
  if (typeof module === 'object' && module.exports) module.exports = quotes;
})(typeof window === 'undefined' ? globalThis : window);
