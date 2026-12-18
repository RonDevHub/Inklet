(() => {
    const script = document.currentScript;
    const nonce = script && script.dataset.cspNonce;
    const assetsBase = script && script.dataset.capAssetsBase;
    if (nonce) {
        window.CAP_SCRIPT_NONCE = nonce;
    }
    if (assetsBase) {
        window.CAP_CUSTOM_WASM_URL = `${assetsBase}/cap_wasm_bg.wasm`;
        window.CAP_CUSTOM_HASHWX_URL = `${assetsBase}/hashwx.wasm`;
    }
})();
