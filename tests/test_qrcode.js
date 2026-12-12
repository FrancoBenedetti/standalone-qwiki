'use strict';

/**
 * Strict ISO/IEC 18004 QR Code Compliance Test Suite
 *
 * Tests the public window.QRCode.generateSvg(text, size, ecl) output by:
 *   1. Parsing the rendered SVG geometry (checking quiet zone & crispEdges)
 *   2. Reconstructing the N×N module grid from the SVG
 *   3. Verifying finder, timing, alignment, dark module, format info (BCH 15,5),
 *      and version info (BCH 18,6 for V7+)
 *   4. Verifying GF(256) Reed-Solomon syndromes = 0 on every block for the
 *      declared Error Correction Level (L, M, Q, H)
 *   5. Unmasking (masks 0–7), de-interleaving, and decoding the UTF-8 payload
 *      strictly per ISO/IEC 18004 (8-bit count for V1–9, 16-bit for V10–40)
 */

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const QR_JS_PATH = path.join(__dirname, '..', 'assets', 'js', 'qrcode.min.js');
const CSS_PATH = path.join(__dirname, '..', 'assets', 'css', 'qwiki.css');

// Load assets/js/qrcode.min.js into a clean browser-like sandbox
function loadQRCode() {
  const code = fs.readFileSync(QR_JS_PATH, 'utf8');
  const sandbox = { window: {} };
  vm.runInNewContext(code, sandbox);
  assert(sandbox.window.QRCode && typeof sandbox.window.QRCode.generateSvg === 'function',
    'window.QRCode.generateSvg must be defined');
  return sandbox.window.QRCode;
}

// ISO/IEC 18004 Table E.1 — Alignment pattern center coordinates (V1..V40)
const ALIGN_POS = [
  [],
  [6, 18], [6, 22], [6, 26], [6, 30], [6, 34],
  [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50], [6, 30, 54],
  [6, 32, 58], [6, 34, 62], [6, 26, 46, 66], [6, 26, 48, 70], [6, 26, 50, 74],
  [6, 30, 54, 78], [6, 30, 56, 82], [6, 30, 58, 86], [6, 34, 62, 90], [6, 28, 50, 72, 94],
  [6, 26, 50, 74, 98], [6, 30, 54, 78, 102], [6, 28, 54, 80, 106], [6, 32, 58, 84, 110],
  [6, 30, 58, 86, 114], [6, 34, 62, 90, 118], [6, 26, 50, 74, 98, 122], [6, 30, 54, 78, 102, 126],
  [6, 26, 52, 78, 104, 130], [6, 30, 56, 82, 108, 134], [6, 34, 60, 86, 112, 138],
  [6, 30, 58, 86, 114, 142], [6, 34, 62, 90, 118, 146], [6, 30, 54, 78, 102, 126, 150],
  [6, 24, 50, 76, 102, 128, 154], [6, 28, 54, 80, 106, 132, 158], [6, 32, 58, 84, 110, 136, 162],
  [6, 26, 54, 82, 110, 138, 166], [6, 30, 58, 86, 114, 142, 170]
];

// ISO/IEC 18004 Table 9 — EC codewords per block & number of blocks by ECL (indexed by format bits: L=1, M=0, Q=3, H=2)
// Format: [ecPerBlock, numBlocks] — block sizes are derived mathematically from totalCodewords(V)
const EC_PER_BLOCK = {
  // L (format bits 01 = 1)
  1: [7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28,
      28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
  // M (format bits 00 = 0)
  0: [10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26,
      26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
  // Q (format bits 11 = 3)
  3: [13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30,
      28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
  // H (format bits 10 = 2)
  2: [17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28,
      30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
};

const NUM_BLOCKS = {
  1: [1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8,
      8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
  0: [1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
      17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
  3: [1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20,
      23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
  2: [1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25,
      25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
};

function getTotalRawCodewords(v) {
  const n = v * 4 + 17;
  let totalBits = n * n - 3 * 64 - 2 * (n - 16) - 31;
  if (v >= 2) {
    const a = ALIGN_POS[v - 1].length;
    totalBits -= (a * a - 3) * 25 - (a - 2) * 10;
  }
  if (v >= 7) {
    totalBits -= 36;
  }
  return Math.floor(totalBits / 8);
}

function getRSBlocksSpec(v, eclBits) {
  const totalCW = getTotalRawCodewords(v);
  const numBlocks = NUM_BLOCKS[eclBits][v - 1];
  const ecPerBlock = EC_PER_BLOCK[eclBits][v - 1];
  const numLong = totalCW % numBlocks;
  const numShort = numBlocks - numLong;
  const shortTotal = Math.floor(totalCW / numBlocks);
  const blocks = [];
  for (let i = 0; i < numShort; i++) blocks.push({ total: shortTotal, data: shortTotal - ecPerBlock });
  for (let i = 0; i < numLong; i++) blocks.push({ total: shortTotal + 1, data: shortTotal + 1 - ecPerBlock });
  return blocks;
}

function stdFormatInfo(eclBits, mask) {
  const data = (eclBits << 3) | mask;
  let d = data << 10;
  while (d >= 1024) d ^= 0x537 << (Math.floor(Math.log2(d)) - 10);
  return ((data << 10) | d) ^ 0x5412;
}

function stdVersionInfo(v) {
  let d = v << 12;
  while (d >= 4096) d ^= 0x1f25 << (Math.floor(Math.log2(d)) - 12);
  return (v << 12) | d;
}

function maskBit(maskPattern, r, c) {
  switch (maskPattern) {
    case 0: return (r + c) % 2 === 0;
    case 1: return r % 2 === 0;
    case 2: return c % 3 === 0;
    case 3: return (r + c) % 3 === 0;
    case 4: return (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
    case 5: return ((r * c) % 2) + ((r * c) % 3) === 0;
    case 6: return (((r * c) % 2) + ((r * c) % 3)) % 2 === 0;
    case 7: return (((r + c) % 2) + ((r * c) % 3)) % 2 === 0;
    default: throw new Error('Invalid mask pattern: ' + maskPattern);
  }
}

/**
 * Parse an SVG produced by QRCode.generateSvg and extract:
 *  - modules: N×N boolean matrix (dark = true)
 *  - quietZone: { top, left, bottom, right } in module units
 *  - hasCrispEdges: boolean
 */
function parseQrSvg(svg) {
  const vbMatch = svg.match(/viewBox="0 0 ([\d.]+) ([\d.]+)"/);
  assert(vbMatch, 'SVG must have viewBox="0 0 W H"');
  const vbW = parseFloat(vbMatch[1]);
  const vbH = parseFloat(vbMatch[2]);
  assert(Math.abs(vbW - vbH) < 0.01, 'SVG viewBox must be square');

  const hasCrispEdges = /shape-rendering="crispEdges"/.test(svg);

  // Support both <path d="M x y h 1 v 1 h -1 z ..."> (integer grid) and <rect x="..." y="..." width="..." height="..." fill="#000000"/>
  const darkCoords = [];

  // Check path-based dark modules (common compact SVG format: M<x>,<y>h<w>v<h>h-<w>z or M <x> <y>h1v1h-1z)
  const pathMatch = svg.match(/<path[^>]*d="([^"]+)"[^>]*>/);
  if (pathMatch) {
    const d = pathMatch[1];
    const cmdRe = /M\s*([\d.]+)[,\s]+([\d.]+)\s*h\s*([\d.]+)\s*v\s*([\d.]+)/gi;
    let m;
    while ((m = cmdRe.exec(d)) !== null) {
      const x = parseFloat(m[1]);
      const y = parseFloat(m[2]);
      const w = parseFloat(m[3]);
      const h = parseFloat(m[4]);
      for (let dy = 0; dy < Math.round(h); dy++) {
        for (let dx = 0; dx < Math.round(w); dx++) {
          darkCoords.push({ x: x + dx, y: y + dy, w: 1 });
        }
      }
    }
  } else {
    const rectRe = /<rect\s+x="([\d.]+)"\s+y="([\d.]+)"\s+width="([\d.]+)"\s+height="([\d.]+)"\s+fill="#000000"/g;
    let m;
    while ((m = rectRe.exec(svg)) !== null) {
      darkCoords.push({ x: parseFloat(m[1]), y: parseFloat(m[2]), w: parseFloat(m[3]) });
    }
  }

  assert(darkCoords.length > 0, 'SVG must contain dark modules');

  // Determine bounding box and module pitch
  let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
  for (const pt of darkCoords) {
    if (pt.x < minX) minX = pt.x;
    if (pt.y < minY) minY = pt.y;
    if (pt.x > maxX) maxX = pt.x;
    if (pt.y > maxY) maxY = pt.y;
  }

  // Estimate cellSize from distinct sorted X coordinates
  const xs = Array.from(new Set(darkCoords.map(p => Math.round(p.x * 1000) / 1000))).sort((a, b) => a - b);
  let cellSize = Infinity;
  for (let i = 1; i < xs.length; i++) {
    const diff = xs[i] - xs[i - 1];
    if (diff > 0.01 && diff < cellSize) cellSize = diff;
  }

  const n = Math.round((maxX - minX) / cellSize) + 1;
  assert((n - 17) % 4 === 0 && n >= 21 && n <= 177,
    `Extracted QR dimension ${n} is not a valid ISO QR size (4*V+17)`);

  const modules = Array.from({ length: n }, () => new Array(n).fill(false));
  for (const pt of darkCoords) {
    const c = Math.round((pt.x - minX) / cellSize);
    const r = Math.round((pt.y - minY) / cellSize);
    if (r >= 0 && r < n && c >= 0 && c < n) modules[r][c] = true;
  }

  const quietZone = {
    left: minX / cellSize,
    top: minY / cellSize,
    right: (vbW - (maxX + cellSize)) / cellSize,
    bottom: (vbH - (maxY + cellSize)) / cellSize,
  };

  return { modules, n, quietZone, hasCrispEdges };
}

/**
 * Strictly verify and decode a QR boolean matrix according to ISO/IEC 18004.
 */
function strictDecodeMatrix(modules) {
  const n = modules.length;
  const v = (n - 17) / 4;
  const errors = [];

  // 1. Verify finder patterns (7x7) at top-left, top-right, bottom-left
  const checkFinder = (r0, c0, name) => {
    for (let r = 0; r < 7; r++) {
      for (let c = 0; c < 7; c++) {
        const expected = (r === 0 || r === 6 || c === 0 || c === 6 || (r >= 2 && r <= 4 && c >= 2 && c <= 4));
        if (modules[r0 + r][c0 + c] !== expected) {
          errors.push(`Finder ${name} corrupted at (${r0 + r},${c0 + c})`);
          return;
        }
      }
    }
  };
  checkFinder(0, 0, 'TL');
  checkFinder(0, n - 7, 'TR');
  checkFinder(n - 7, 0, 'BL');

  // 2. Verify timing patterns
  for (let i = 8; i < n - 8; i++) {
    if (modules[6][i] !== (i % 2 === 0)) errors.push(`Horizontal timing error at col ${i}`);
    if (modules[i][6] !== (i % 2 === 0)) errors.push(`Vertical timing error at row ${i}`);
  }

  // 3. Verify dark module
  if (!modules[n - 8][8]) errors.push(`Dark module missing at (${n - 8}, 8)`);

  // 4. Verify both copies of Format Information
  let fmt1 = 0, fmt2 = 0;
  for (let i = 0; i < 15; i++) {
    let r1, c1;
    if (i < 6) { r1 = i; c1 = 8; }
    else if (i === 6) { r1 = 7; c1 = 8; }
    else if (i === 7) { r1 = 8; c1 = 8; }
    else if (i === 8) { r1 = 8; c1 = 7; }
    else { r1 = 8; c1 = 14 - i; }
    if (modules[r1][c1]) fmt1 |= (1 << i);

    let r2, c2;
    if (i < 8) { r2 = 8; c2 = n - 1 - i; }
    else { r2 = n - 15 + i; c2 = 8; }
    if (modules[r2][c2]) fmt2 |= (1 << i);
  }
  if (fmt1 !== fmt2) errors.push(`Format info copies differ: 0x${fmt1.toString(16)} vs 0x${fmt2.toString(16)}`);
  const unmaskedFmt = fmt1 ^ 0x5412;
  const eclBits = (unmaskedFmt >> 13) & 3;
  const maskPattern = (unmaskedFmt >> 10) & 7;
  if (fmt1 !== stdFormatInfo(eclBits, maskPattern)) {
    errors.push(`Format info BCH invalid: got 0x${fmt1.toString(16)}, expected 0x${stdFormatInfo(eclBits, maskPattern).toString(16)}`);
  }

  // 5. Verify both copies of Version Information (V >= 7)
  if (v >= 7) {
    let ver1 = 0, ver2 = 0;
    for (let i = 0; i < 18; i++) {
      if (modules[Math.floor(i / 3)][(i % 3) + n - 11]) ver1 |= (1 << i);
      if (modules[(i % 3) + n - 11][Math.floor(i / 3)]) ver2 |= (1 << i);
    }
    const expVer = stdVersionInfo(v);
    if (ver1 !== expVer || ver2 !== expVer) {
      errors.push(`Version info invalid for V${v}: got 0x${ver1.toString(16)} / 0x${ver2.toString(16)}, expected 0x${expVer.toString(16)}`);
    }
  }

  // 6. Build function module mask
  const isFunc = Array.from({ length: n }, () => new Array(n).fill(false));
  const markRect = (r0, c0, h, w) => {
    for (let r = r0; r < r0 + h; r++)
      for (let c = c0; c < c0 + w; c++)
        if (r >= 0 && r < n && c >= 0 && c < n) isFunc[r][c] = true;
  };
  markRect(0, 0, 9, 9);
  markRect(0, n - 8, 9, 8);
  markRect(n - 8, 0, 8, 9);
  for (let i = 0; i < n; i++) { isFunc[6][i] = true; isFunc[i][6] = true; }
  const align = ALIGN_POS[v - 1];
  for (const r of align) {
    for (const c of align) {
      if ((r <= 8 && c <= 8) || (r <= 8 && c >= n - 8) || (r >= n - 8 && c <= 8)) continue;
      markRect(r - 2, c - 2, 5, 5);
    }
  }
  if (v >= 7) {
    markRect(0, n - 11, 6, 3);
    markRect(n - 11, 0, 3, 6);
  }

  // 7. Extract and unmask bitstream
  const bits = [];
  let dir = -1;
  for (let col = n - 1; col > 0; col -= 2) {
    if (col === 6) col--;
    for (let step = 0; step < n; step++) {
      const row = dir === -1 ? (n - 1 - step) : step;
      for (let dc = 0; dc < 2; dc++) {
        const c = col - dc;
        if (!isFunc[row][c]) {
          let bit = modules[row][c] ? 1 : 0;
          if (maskBit(maskPattern, row, c)) bit ^= 1;
          bits.push(bit);
        }
      }
    }
    dir = -dir;
  }

  const codewords = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) {
    let b = 0;
    for (let j = 0; j < 8; j++) b = (b << 1) | bits[i + j];
    codewords.push(b);
  }

  // 8. De-interleave & verify GF(256) Reed-Solomon syndromes
  const blocks = getRSBlocksSpec(v, eclBits).map(b => ({ ...b, dc: [], ec: [] }));
  const maxDc = Math.max(...blocks.map(b => b.data));
  const maxEc = Math.max(...blocks.map(b => b.total - b.data));
  let idx = 0;
  for (let i = 0; i < maxDc; i++) for (const b of blocks) if (i < b.data) b.dc.push(codewords[idx++]);
  for (let i = 0; i < maxEc; i++) for (const b of blocks) if (i < b.total - b.data) b.ec.push(codewords[idx++]);

  const exp = new Array(512), log = new Array(256);
  let x = 1;
  for (let i = 0; i < 255; i++) {
    exp[i] = x; exp[i + 255] = x; log[x] = i;
    x <<= 1; if (x & 0x100) x ^= 0x11d;
  }

  for (let bi = 0; bi < blocks.length; bi++) {
    const b = blocks[bi];
    const cw = b.dc.concat(b.ec);
    for (let j = 0; j < b.ec.length; j++) {
      let s = 0;
      for (const byte of cw) s = (s === 0 ? 0 : exp[log[s] + j]) ^ byte;
      if (s !== 0) {
        errors.push(`Reed-Solomon ECC failed on block ${bi} (ECL=${eclBits}, V${v})`);
        break;
      }
    }
  }

  // 9. Decode Byte-mode payload (8-bit count for V1..9, 16-bit for V10..40)
  const dataBits = [];
  for (const b of blocks) for (const byte of b.dc) for (let k = 7; k >= 0; k--) dataBits.push((byte >> k) & 1);
  let pos = 0;
  const readBits = (k) => {
    let val = 0;
    for (let i = 0; i < k; i++) val = (val << 1) | (dataBits[pos++] || 0);
    return val;
  };
  const mode = readBits(4);
  if (mode !== 4) errors.push(`Expected Byte mode (4), got ${mode}`);
  const lenBits = v >= 10 ? 16 : 8;
  const byteLen = readBits(lenBits);
  const rawBytes = [];
  for (let i = 0; i < byteLen && pos + 8 <= dataBits.length; i++) {
    rawBytes.push(readBits(8));
  }
  if (rawBytes.length !== byteLen) {
    errors.push(`Byte count mismatch: header=${byteLen}, available=${rawBytes.length}`);
  }
  const decodedText = Buffer.from(rawBytes).toString('utf8');

  return { v, eclBits, maskPattern, decodedText, errors };
}

// =========================================================================
// Run test cases
// =========================================================================
const QRCode = loadQRCode();
let passed = 0;
let failed = 0;

function runTest(name, fn) {
  try {
    fn();
    console.log(`  PASS  ${name}`);
    passed++;
  } catch (err) {
    console.error(`  FAIL  ${name}\n        ${err.message}`);
    failed++;
  }
}

console.log('Running ISO/IEC 18004 QR Code Compliance Tests...');

const cases = [
  { name: 'Short Share URL (V3-H, 20 chars)', text: 'https://a.co/?s=1234', ecl: 2, expectedEcl: 2 },
  { name: 'Medium Share URL (V6-H, 55 chars)', text: 'https://wiki.example.com/docs/?share=a1b2c3d4e5f6071899', ecl: 2, expectedEcl: 2 },
  { name: 'Typical Share URL (V7-H, 60 chars — BCH version info)', text: 'https://wiki.example.com/user-docs/?share=a1b2c3d4e5f6071899', ecl: 2, expectedEcl: 2 },
  { name: 'Subfolder Share URL (V8-H, 75 chars — BCH version info)', text: 'https://wiki.mobioplus.co.za/standalone-qwiki/?share=a1b2c3d4e5f60718abcdef', ecl: 2, expectedEcl: 2 },
  { name: 'Long Share URL (V10-H, 105 chars — 16-bit byte length)', text: 'https://wiki.mobioplus.co.za/projects/standalone-qwiki/documentation/?doc=getting-started&share=a1b2c3d4e', ecl: 2, expectedEcl: 2 },
  { name: 'Very Long Share URL (V11+-H, 150 chars — no V1 overflow)', text: 'https://wiki.mobioplus.co.za/projects/standalone-qwiki/very-long-subpath/documentation/manual/?doc=getting-started-guide&section=wiring&share=a1b2c3d4', ecl: 2, expectedEcl: 2 },
  { name: 'Extra Long URL (V16+-H, 260 chars)', text: 'https://wiki.example.com/org/department/plant-04/equipment-manuals/conveyor-line-b/electrical-schematics/?doc=panel-overview&rev=2026-12&share=' + 'a1b2c3d4'.repeat(15), ecl: 2, expectedEcl: 2 },
  { name: '2FA TOTP otpauth URI with default ECL (Level M, ecl=0)', text: 'otpauth://totp/Standalone%20Qwiki:admin?secret=JBSWY3DPEHPK3PXP&issuer=Standalone%20Qwiki', ecl: undefined, expectedEcl: 0 },
  { name: 'Explicit Level L (ecl=1)', text: 'https://wiki.example.com/docs/?share=0123456789abcdef', ecl: 1, expectedEcl: 1 },
  { name: 'Explicit Level M (ecl=0)', text: 'https://wiki.example.com/docs/?share=0123456789abcdef', ecl: 0, expectedEcl: 0 },
  { name: 'Explicit Level Q (ecl=3)', text: 'https://wiki.example.com/docs/?share=0123456789abcdef', ecl: 3, expectedEcl: 3 },
  { name: 'UTF-8 multi-byte characters (Level M)', text: 'https://wiki.example.com/über-uns/日本語?share=abcd1234', ecl: 0, expectedEcl: 0 },
];

for (const tc of cases) {
  runTest(tc.name, () => {
    const svg = tc.ecl === undefined
      ? QRCode.generateSvg(tc.text, 180)
      : QRCode.generateSvg(tc.text, 180, tc.ecl);
    const parsed = parseQrSvg(svg);

    // Check 4-module quiet zone on all four sides (ISO/IEC 18004 §6.3.1)
    for (const side of ['top', 'right', 'bottom', 'left']) {
      assert(parsed.quietZone[side] >= 3.99,
        `Quiet zone on ${side} is ${parsed.quietZone[side].toFixed(2)} modules; ISO/IEC 18004 requires >= 4`);
    }

    // Check crispEdges rendering for screen scannability
    assert(parsed.hasCrispEdges, 'SVG should set shape-rendering="crispEdges" to prevent subpixel blur on screens');

    // Strict ISO decode & verification
    const decoded = strictDecodeMatrix(parsed.modules);
    assert.strictEqual(decoded.errors.length, 0,
      `ISO/IEC 18004 violations: ${decoded.errors.join('; ')}`);
    assert.strictEqual(decoded.eclBits, tc.expectedEcl,
      `Expected ECL bits ${tc.expectedEcl}, got ${decoded.eclBits}`);
    assert.strictEqual(decoded.decodedText, tc.text,
      `Decoded payload mismatch:\n          expected: ${tc.text}\n          got:      ${decoded.decodedText}`);
  });
}

runTest('Best mask selection chooses among masks 0–7 (not blindly hardcoded to 0)', () => {
  const masks = new Set();
  for (let i = 0; i < 20; i++) {
    const svg = QRCode.generateSvg(`https://wiki.example.com/doc-${i}/?share=abcdef01234567${String(i).padStart(2, '0')}`, 180, 2);
    const parsed = parseQrSvg(svg);
    const decoded = strictDecodeMatrix(parsed.modules);
    assert.strictEqual(decoded.errors.length, 0, decoded.errors.join('; '));
    masks.add(decoded.maskPattern);
  }
  assert(masks.size > 1, `Expected mask optimization to select multiple mask patterns across inputs, only saw: ${Array.from(masks).join(', ')}`);
});

runTest('Share modal CSS renders QR preview large enough for screen scanning (>= 140px)', () => {
  const css = fs.readFileSync(CSS_PATH, 'utf8');
  const match = css.match(/\.share-qr-preview\s+svg\s*\{[^}]*width:\s*(\d+)px/);
  assert(match, 'Could not find .share-qr-preview svg width in qwiki.css');
  const px = parseInt(match[1], 10);
  assert(px >= 140, `.share-qr-preview svg width is ${px}px; should be >= 140px for reliable screen scanning`);
});

console.log(`\nResults: ${passed} passed, ${failed} failed.`);
process.exit(failed === 0 ? 0 : 1);
