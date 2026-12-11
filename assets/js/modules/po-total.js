function roundUpPoTotal(amount) {
    // Match the server calculation at exact cent boundaries.
    return Math.ceil(Number((amount * 100).toFixed(8))) / 100;
}
