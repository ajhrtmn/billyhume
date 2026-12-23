/**
 * Account → Profile → Sign-in details (BHI_AccountDetails): the current-password box only shows
 * once the email is different from the saved one. Without this script it is simply always there.
 */
(function () {
    const email = document.querySelector<HTMLInputElement>('[data-bhi-saved-email]');
    const box = document.querySelector<HTMLElement>('[data-bhi-email-password]');
    const password = box?.querySelector<HTMLInputElement>('input');
    if (!email || !box || !password) return;

    function update() {
        const typed = email!.value.trim().toLowerCase();
        const changing = typed !== '' && typed !== (email!.dataset.bhiSavedEmail || '').toLowerCase();
        box!.hidden = !changing;
        password!.required = changing;
        if (!changing) password!.value = '';
    }
    email.addEventListener('input', update);
    email.addEventListener('change', update);
    // Coming back with the browser's Back button can restore a typed email.
    window.addEventListener('pageshow', update);
    update();
})();
