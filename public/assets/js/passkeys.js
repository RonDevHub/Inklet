(() => {
    const base64UrlToBuffer = value => {
        const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
        const padded = base64 + '='.repeat((4 - base64.length % 4) % 4);
        const binary = atob(padded);
        return Uint8Array.from(binary, character => character.charCodeAt(0)).buffer;
    };
    const bufferToBase64Url = value => {
        const bytes = new Uint8Array(value);
        let binary = '';
        bytes.forEach(byte => { binary += String.fromCharCode(byte); });
        return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
    };
    const prepareOptions = options => {
        options.challenge = base64UrlToBuffer(options.challenge);
        if (options.user) options.user.id = base64UrlToBuffer(options.user.id);
        if (Array.isArray(options.excludeCredentials)) {
            options.excludeCredentials = options.excludeCredentials.map(item => ({
                ...item,
                id: base64UrlToBuffer(item.id)
            }));
        }
        if (Array.isArray(options.allowCredentials)) {
            options.allowCredentials = options.allowCredentials.map(item => ({
                ...item,
                id: base64UrlToBuffer(item.id)
            }));
        }
        return options;
    };
    const serializeCredential = credential => {
        const response = credential.response;
        const data = {
            id: credential.id,
            rawId: bufferToBase64Url(credential.rawId),
            type: credential.type,
            response: {
                clientDataJSON: bufferToBase64Url(response.clientDataJSON)
            }
        };
        if (response.attestationObject) {
            data.response.attestationObject = bufferToBase64Url(response.attestationObject);
        }
        if (response.authenticatorData) {
            data.response.authenticatorData = bufferToBase64Url(response.authenticatorData);
        }
        if (response.signature) {
            data.response.signature = bufferToBase64Url(response.signature);
        }
        if (response.userHandle) {
            data.response.userHandle = bufferToBase64Url(response.userHandle);
        } else {
            data.response.userHandle = null;
        }
        return data;
    };
    const send = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: {'Accept': 'application/json'}
        });
        const text = await response.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch (error) {
            const failure = new Error(
                `The server returned an unexpected response (HTTP ${response.status}). Please check the server logs.`
            );
            failure.responseStatus = response.status;
            throw failure;
        }
        if (!response.ok) {
            const failure = new Error(data.error || 'The passkey request could not be completed.');
            failure.code = data.code || '';
            throw failure;
        }
        return data;
    };
    const showError = error => {
        const message = error && error.name === 'NotAllowedError'
            ? 'The passkey request was cancelled or no passkey was selected.'
            : (error && error.message) || 'The passkey request could not be completed.';
        if (window.InkletToast) {
            window.InkletToast.show(message, 'error');
        } else {
            console.error(message);
        }
    };
    const hasWebAuthn = Boolean(
        window.PublicKeyCredential
        && navigator.credentials
        && typeof navigator.credentials.create === 'function'
        && typeof navigator.credentials.get === 'function'
    );

    const loginButton = document.querySelector('#passkey-login-button');
    const loginForm = document.querySelector('#login-form');
    if (loginButton && loginForm) {
        if (hasWebAuthn) {
            document.querySelector('#passkey-login').hidden = false;
            loginButton.hidden = false;
            loginButton.addEventListener('click', async () => {
                loginButton.disabled = true;
                try {
                    const formData = new FormData();
                    formData.append('_csrf', loginForm.querySelector('[name="_csrf"]').value);
                    if (document.querySelector('#passkey-remember-me:checked')) {
                        formData.append('remember_me', '1');
                    }
                    const options = await send('/passkeys/login/options', formData);
                    const credential = await navigator.credentials.get({
                        publicKey: prepareOptions(options.publicKey)
                    });
                    if (!credential) throw new Error('No passkey was selected.');

                    const completion = new FormData();
                    completion.append('_csrf', loginForm.querySelector('[name="_csrf"]').value);
                    completion.append('credential', JSON.stringify(serializeCredential(credential)));
                    const result = await send('/passkeys/login', completion);
                    if (!['/dashboard', '/login/2fa', '/login'].includes(result.redirect)) {
                        throw new Error('The server returned an invalid sign-in destination.');
                    }
                    window.location.assign(result.redirect);
                } catch (error) {
                    showError(error);
                } finally {
                    loginButton.disabled = false;
                }
            });
        }
    }

    const registrationForm = document.querySelector('#passkey-registration-form');
    const registrationButton = document.querySelector('#passkey-register-button');
    const unsupportedMessage = document.querySelector('#passkey-register-unsupported');
    if (registrationForm && registrationButton && unsupportedMessage) {
        if (!hasWebAuthn) {
            unsupportedMessage.hidden = false;
        } else {
            registrationButton.hidden = false;
            registrationButton.addEventListener('click', async () => {
                const password = registrationForm.querySelector('[name="current_password"]');
                if (!password.reportValidity()) return;
                registrationButton.disabled = true;
                try {
                    const optionsBody = new FormData();
                    optionsBody.append('_csrf', registrationForm.querySelector('[name="_csrf"]').value);
                    optionsBody.append('current_password', password.value);
                    const options = await send('/settings/security/passkeys/options', optionsBody);
                    const credential = await navigator.credentials.create({
                        publicKey: prepareOptions(options.publicKey)
                    });
                    if (!credential) throw new Error('Passkey creation was cancelled.');
                    const completion = new FormData();
                    completion.append('_csrf', registrationForm.querySelector('[name="_csrf"]').value);
                    completion.append('name', registrationForm.querySelector('[name="name"]').value);
                    completion.append('credential', JSON.stringify(serializeCredential(credential)));
                    await send('/settings/security/passkeys', completion);
                    window.location.assign('/settings/security?passkey_added=1');
                } catch (error) {
                    if (error && error.responseStatus >= 200 && error.responseStatus < 300) {
                        window.location.assign('/settings/security');
                    } else {
                        showError(error);
                    }
                } finally {
                    registrationButton.disabled = false;
                }
            });
        }
    }
})();
