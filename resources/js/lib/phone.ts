import countries from '@/data/phone-countries.json';

export { countries };
export const phoneDigits = (value: string) =>
  value.replace(/[٠-٩۰-۹]/g, (digit) => String(digit.charCodeAt(0) % 16));
const compact = (value: string) =>
  phoneDigits(value)
    .trim()
    .replace(/[\s().-]/g, '');

export function splitPhone(value: string, preferred = 'EG') {
  const number = compact(value).replace(/^00/, '+');
  if (!number.startsWith('+')) return { country: preferred, national: value, custom: '' };
  const digits = number.slice(1);
  const matches = countries.filter((country) => digits.startsWith(country.code));
  const longest = Math.max(0, ...matches.map((country) => country.code.length));
  const candidates = matches.filter((country) => country.code.length === longest);
  const match =
    candidates.find((country) => country.iso === preferred) ??
    candidates.find((country) => country.main) ??
    candidates[0];
  if (!match) return { country: 'OTHER', custom: digits.slice(0, 3), national: digits.slice(3) };
  return { country: match.iso, custom: '', national: digits.slice(match.code.length) };
}

export function joinPhone(national: string, country: string, custom = '') {
  let number = compact(national);
  if (!number) return '';
  const selected = countries.find((entry) => entry.iso === country);
  if (selected?.trunk && number.startsWith(selected.trunk))
    number = number.slice(selected.trunk.length);
  if (selected?.code === '1' && number.length === 11 && number.startsWith('1'))
    number = number.slice(1);
  return `+${selected?.code ?? compact(custom)}${number}`;
}

export function countryFlag(iso: string) {
  return iso === 'OTHER'
    ? '🌐'
    : String.fromCodePoint(...[...iso].map((letter) => 127397 + letter.charCodeAt(0)));
}
