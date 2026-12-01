import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

// Run the real page script with only the OTP field present.
const documentListeners = new Map();
const inputListeners = new Map();
let submissions = 0;
const verificationTemplate = readFileSync(new URL('../../views/auth/verify.php', import.meta.url), 'utf8');
const codeAttributes = verificationTemplate.match(/id="code"[\s\S]*?>/)?.[0];
assert.ok(codeAttributes, 'The verification form exposes a code input');
const nativeMaxLength = Number(codeAttributes.match(/\bmaxlength="(\d+)"/)?.[1] ?? -1);
const field = {
  value: '',
  maxLength: nativeMaxLength,
  form: { requestSubmit() { submissions++; } },
  addEventListener(name, callback) { inputListeners.set(name, callback); },
};
const document = {
  querySelector() { return null; },
  querySelectorAll(selector) { return selector === '.otp-input' ? [field] : []; },
  addEventListener(name, callback) {
    const callbacks = documentListeners.get(name) ?? [];
    callbacks.push(callback);
    documentListeners.set(name, callbacks);
  },
};

runInNewContext(readFileSync(new URL('../../public/js/app.js', import.meta.url), 'utf8'), {
  document,
  window: {},
  sessionStorage: { removeItem() {} },
});
for (const callback of documentListeners.get('DOMContentLoaded') ?? []) callback();

for (const digit of '01234567') {
  field.value += digit;
  inputListeners.get('input')();
}
assert.equal(field.value, '01234567', 'Typing must preserve the entire eight-digit code');
assert.equal(submissions, 0, 'Typing six digits must not submit before the remaining digits are entered');

field.value = '0123 4567';
inputListeners.get('input')();
assert.equal(field.value, '01234567', 'Pasting a spaced eight-digit code must preserve every digit');
assert.equal(submissions, 0, 'Verification remains an explicit button submission');

for (const [pasted, expected] of [['0 1 2 3 4 5 6 7', '01234567'], ['01234 56789', '0123456789']]) {
  // Browsers apply maxlength to the pasted text before firing the input event.
  field.value = field.maxLength > 0 ? pasted.slice(0, field.maxLength) : pasted;
  inputListeners.get('input')();
  assert.equal(field.value, expected, 'Native input limits must not discard digits from a formatted paste');
}

field.value = '012345678901';
inputListeners.get('input')();
assert.equal(field.value, '0123456789', 'The code field respects its ten-digit maximum');
console.log('ok - typed and pasted OTPs remain complete until the passenger verifies');
