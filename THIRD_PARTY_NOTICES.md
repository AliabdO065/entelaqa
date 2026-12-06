# Third-party source notices

Country calling-code facts in `resources/js/data/phone-countries.json` were extracted on 2026-11-10 from Google's [libphonenumber metadata](https://github.com/google/libphonenumber/blob/master/resources/PhoneNumberMetadata.xml), Copyright (C) 2009 The Libphonenumber Authors, Apache License 2.0. Only territory, calling code, main-region and simple trunk-prefix facts are bundled; no libphonenumber runtime dependency or remote lookup is used. The license is in `licenses/phone-country-metadata-Apache-2.0.txt` and included in build notices. Country labels use the browser's Intl.DisplayNames.

QR generation uses qrcode-generator 2.0.4 (Copyright (c) 2009 Kazuhiko Arase), MIT. Camera decoding uses qr-scanner 1.4.2 (Copyright (c) 2017 Nimiq), MIT. Their original license texts are emitted in `public/build/licenses` with the production build; neither library receives student data through an external service.

The adapted Laravel runtime/starter structure is from Laravel (Copyright (c) Taylor Otwell). The local shadcn-vue Button pattern is from shadcn-vue (Copyright (c) 2023 radix-vue). These portions are available under the MIT License below. Application-specific work is governed separately by the repository owner.

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.

Self-hosted Cairo and Inter font files retain their respective SIL Open Font License notices, emitted into `public/build/licenses` during the production build. Installed dependencies retain their own notices and licenses.
