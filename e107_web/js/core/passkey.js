/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Runs the passkey ceremony of every form[data-passkey-ceremony] on the page and sends the browser's answer back with the form,
 * at once unless the form carries data-passkey-wait, then on its button; on the list, puts a note in place of the form to add one
 * where this page or this browser cannot make a passkey.
 */
(function (window, document) {
    'use strict';

    function toBytes(data) {
        if (data instanceof ArrayBuffer) {
            return new Uint8Array(data);
        }

        return new Uint8Array(data.buffer, data.byteOffset, data.byteLength);
    }

    function toBase64url(data) {
        var bytes = toBytes(data);
        var binary = '';
        var i;

        for (i = 0; i < bytes.length; i++) {
            binary += String.fromCharCode(bytes[i]);
        }

        return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function fromBase64url(text) {
        var base64 = String(text).replace(/-/g, '+').replace(/_/g, '/');
        var binary;
        var bytes;
        var i;

        while (base64.length % 4) {
            base64 += '=';
        }

        binary = window.atob(base64);
        bytes = new Uint8Array(binary.length);

        for (i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }

        return bytes.buffer;
    }

    function copy(source) {
        var target = {};
        var key;

        for (key in source) {
            if (Object.prototype.hasOwnProperty.call(source, key)) {
                target[key] = source[key];
            }
        }

        return target;
    }

    function descriptors(list) {
        var out = [];
        var descriptor;
        var i;

        for (i = 0; list && i < list.length; i++) {
            descriptor = copy(list[i]);
            descriptor.id = fromBase64url(list[i].id);
            out.push(descriptor);
        }

        return out;
    }

    function creationOptions(json) {
        var options = copy(json);

        options.challenge = fromBase64url(json.challenge);
        options.user = copy(json.user);
        options.user.id = fromBase64url(json.user.id);
        options.excludeCredentials = descriptors(json.excludeCredentials);

        return options;
    }

    function requestOptions(json) {
        var options = copy(json);

        options.challenge = fromBase64url(json.challenge);
        options.allowCredentials = descriptors(json.allowCredentials);

        return options;
    }

    function extensionResults(credential) {
        return copy(credential.getClientExtensionResults ? credential.getClientExtensionResults() : {});
    }

    function registrationAnswer(credential) {
        var response = credential.response;

        return {
            id: credential.id,
            rawId: toBase64url(credential.rawId),
            type: credential.type,
            authenticatorAttachment: credential.authenticatorAttachment || null,
            clientExtensionResults: extensionResults(credential),
            response: {
                clientDataJSON: toBase64url(response.clientDataJSON),
                attestationObject: toBase64url(response.attestationObject),
                transports: response.getTransports ? response.getTransports() : []
            }
        };
    }

    function authenticationAnswer(credential) {
        var response = credential.response;

        return {
            id: credential.id,
            rawId: toBase64url(credential.rawId),
            type: credential.type,
            authenticatorAttachment: credential.authenticatorAttachment || null,
            clientExtensionResults: extensionResults(credential),
            response: {
                clientDataJSON: toBase64url(response.clientDataJSON),
                authenticatorData: toBase64url(response.authenticatorData),
                signature: toBase64url(response.signature),
                userHandle: response.userHandle ? toBase64url(response.userHandle) : null
            }
        };
    }

    function ask(ceremony, options) {
        if (ceremony === 'create') {
            return window.navigator.credentials.create({publicKey: creationOptions(options)}).then(registrationAnswer);
        }

        return window.navigator.credentials.get({publicKey: requestOptions(options)}).then(authenticationAnswer);
    }

    function setShown(element, shown) {
        if (element) {
            element.hidden = !shown;
        }
    }

    function attach(form) {
        var button = form.querySelector('[data-passkey-start]');
        var answer = form.querySelector('[data-passkey-answer]');
        var failed = form.querySelector('[data-passkey-failed]');
        var busy = false;
        var answered = false;

        function run() {
            if (busy || answered) {
                return;
            }

            busy = true;
            setShown(failed, false);

            if (button) {
                button.disabled = true;
            }

            function retry() {
                busy = false;
                setShown(failed, true);

                if (button) {
                    button.disabled = false;
                }
            }

            try {
                ask(form.getAttribute('data-passkey-ceremony'), JSON.parse(form.getAttribute('data-passkey-options'))).then(function (json) {
                    answered = true;
                    answer.value = JSON.stringify(json);
                    form.submit();
                }, retry);
            } catch (error) {
                retry();
            }
        }

        if (!window.PublicKeyCredential || !window.navigator.credentials || !answer) {
            setShown(form.querySelector('[data-passkey-unsupported]'), true);
            setShown(button, false);

            return;
        }

        if (button) {
            button.addEventListener('click', run);
        }

        if (!form.hasAttribute('data-passkey-wait')) {
            run();
        }
    }

    function childWith(container, attribute) {
        var children = container.children;
        var i;

        for (i = 0; i < children.length; i++) {
            if (children[i].hasAttribute(attribute)) {
                return children[i];
            }
        }

        return null;
    }

    function offerAddingWhereItCanWork(offer) {
        var add = childWith(offer, 'data-passkey-add');
        var note = null;

        if (window.isSecureContext === false) {
            note = childWith(offer, 'data-passkey-insecure');
        } else if (!window.PublicKeyCredential || !window.navigator.credentials) {
            note = childWith(offer, 'data-passkey-unsupported');
        }

        if (add && note) {
            setShown(note, true);
            setShown(add, false);
        }
    }

    function attachAll() {
        var offers = document.querySelectorAll('[data-passkey-offer]');
        var forms = document.querySelectorAll('form[data-passkey-ceremony]');
        var i;

        for (i = 0; i < offers.length; i++) {
            offerAddingWhereItCanWork(offers[i]);
        }

        for (i = 0; i < forms.length; i++) {
            attach(forms[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', attachAll);
    } else {
        attachAll();
    }
}(window, document));
