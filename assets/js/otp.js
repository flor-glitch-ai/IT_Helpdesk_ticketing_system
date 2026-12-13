const form = document.getElementById('otp');
const code = document.getElementById('code');
const verify = document.getElementById('verify');
const resend = document.getElementById('resend');
const expiry = document.getElementById('expiry');
const start = Date.now();

function clock(seconds) {
    return [Math.floor(seconds / 60), seconds % 60].map(n => String(n).padStart(2, '0')).join(':');
}

function tick() {
    const elapsed = Math.floor((Date.now() - start) / 1000);
    const life = Number(form.dataset.life) - elapsed;
    const wait = Number(form.dataset.wait) - elapsed;
    verify.disabled = life <= 0;
    resend.disabled = wait > 0;
    expiry.textContent = life > 0 ? 'Code expires in ' + clock(life) : 'Code unavailable. Request a new one.';
    resend.textContent = wait > 0 ? 'Resend in ' + clock(wait) : 'Resend code';
}
tick();
setInterval(tick, 1000);
code.addEventListener('input', () => {
    const digits = code.value.replace(/\D/g, '').slice(0, 6);
    if (digits !== code.value) code.value = digits;
});
form.addEventListener('submit', event => {
    if (form.hasAttribute('aria-busy')) return event.preventDefault();
    form.setAttribute('aria-busy', 'true');
    document.getElementById('busy').textContent = event.submitter === resend ? 'Sending?' : 'Verifying?';
});
window.addEventListener('pageshow', event => {
    if (event.persisted) window.location.reload();
});
