const password = document.getElementById('password');
const confirmation = document.getElementById('confirm');
const meter = document.querySelector('.strength');
const strength = document.getElementById('strength');
const match = document.getElementById('match');
const encoder = new TextEncoder();

document.querySelectorAll('.password-toggle').forEach(button => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    const label = input.labels[0].textContent.toLowerCase();
    button.hidden = false;
    button.addEventListener('click', () => {
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        button.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + label);
    });
});

function updateFeedback() {
    const value = password.value;
    const bytes = encoder.encode(value).length;
    const tooLong = bytes > 72;
    const length = Array.from(value).length;
    const tooShort = length < password.minLength;
    password.setCustomValidity(tooLong ? 'Use no more than 72 bytes.' :
        value && tooShort ? 'Use at least ' + password.minLength + ' characters.' : '');

    // Strength is guidance only. The server enforces the password policy.
    const unique = new Set(value).size;
    let level = 0;
    let text = 'Strength';
    if (tooLong) {
        level = 1;
        text = 'Over 72 bytes';
    } else if (value) {
        level = tooShort || unique < 6 ? 1 : length >= 16 && unique >= 10 ? 3 : 2;
        text = ['','Weak','Fair','Strong'][level];
    }
    meter.dataset.level = level;
    meter.style.setProperty('--fill', (level / 3 * 100) + '%');
    strength.textContent = text;

    const same = value === confirmation.value;
    const mismatch = confirmation.value && !same ? 'Passwords do not match.' : '';
    confirmation.setCustomValidity(mismatch);
    match.dataset.match = same;
    match.textContent = confirmation.value ? mismatch || 'Passwords match.' : '';
}

meter.hidden = false;
password.form.addEventListener('input', updateFeedback);
window.addEventListener('pageshow', updateFeedback);
updateFeedback();
