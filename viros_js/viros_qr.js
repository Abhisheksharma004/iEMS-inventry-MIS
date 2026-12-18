/**
 * iEMS - Lightweight Offline QR Code SVG Generator (Byte Mode, EC-L, V1-V4)
 * File: viros_js/viros_qr.js
 */
window.virosRenderQrSvg = function (text, sizePx = 96) {
    const data = unescape(encodeURIComponent(String(text || '')));
    const len = data.length;

    // Version capacities (EC Level L, Byte mode): [ver, dataBytes, ecBytes, alignPos]
    const specs = [
        [1, 19, 7, []],
        [2, 34, 10, [6, 18]],
        [3, 55, 15, [6, 22]],
        [4, 80, 20, [6, 26]]
    ];
    let spec = specs.find(s => len <= s[1] - 2) || specs[3];
    const [ver, dataCap, ecCount, alignCoords] = spec;
    const size = 17 + ver * 4;

    // 1. Encode bit stream (Mode 0100 + 8-bit length + bytes + terminator + pad)
    const bits = [];
    const pushBits = (val, n) => { for (let i = n - 1; i >= 0; i--) bits.push((val >> i) & 1); };
    pushBits(4, 4);
    pushBits(Math.min(len, dataCap - 2), 8);
    for (let i = 0; i < Math.min(len, dataCap - 2); i++) pushBits(data.charCodeAt(i), 8);
    pushBits(0, Math.min(4, dataCap * 8 - bits.length));
    while (bits.length % 8 !== 0) bits.push(0);
    const padBytes = [0xEC, 0x11];
    let pi = 0;
    while (bits.length < dataCap * 8) { pushBits(padBytes[pi % 2], 8); pi++; }

    const codewords = [];
    for (let i = 0; i < bits.length; i += 8) {
        let b = 0;
        for (let j = 0; j < 8; j++) b = (b << 1) | bits[i + j];
        codewords.push(b);
    }

    // 2. GF(256) Reed-Solomon EC (poly 0x11D)
    const exp = new Uint8Array(512), log = new Uint8Array(256);
    let x = 1;
    for (let i = 0; i < 255; i++) {
        exp[i] = x; log[x] = i;
        x = (x << 1) ^ (x & 0x80 ? 0x11D : 0);
    }
    for (let i = 255; i < 512; i++) exp[i] = exp[i - 255];
    const gfMul = (a, b) => (a === 0 || b === 0) ? 0 : exp[log[a] + log[b]];

    let gen = [1];
    for (let i = 0; i < ecCount; i++) {
        const next = new Array(gen.length + 1).fill(0);
        const factor = exp[i];
        for (let j = 0; j < gen.length; j++) {
            next[j] ^= gen[j];
            next[j + 1] ^= gfMul(gen[j], factor);
        }
        gen = next;
    }

    const msg = codewords.concat(new Array(ecCount).fill(0));
    for (let i = 0; i < codewords.length; i++) {
        const coef = msg[i];
        if (coef !== 0) {
            for (let j = 0; j < gen.length; j++) msg[i + j] ^= gfMul(gen[j], coef);
        }
    }
    const finalBytes = codewords.concat(msg.slice(codewords.length));
    const allBits = [];
    finalBytes.forEach(b => { for (let i = 7; i >= 0; i--) allBits.push((b >> i) & 1); });

    // 3. Matrix & Function Patterns
    const mat = Array.from({ length: size }, () => new Int8Array(size).fill(-1));
    const isFunc = Array.from({ length: size }, () => new Uint8Array(size));
    const setMod = (r, c, v, fn = 1) => {
        if (r >= 0 && r < size && c >= 0 && c < size) {
            mat[r][c] = v;
            if (fn) isFunc[r][c] = 1;
        }
    };

    const drawFinder = (r0, c0) => {
        for (let dr = -1; dr <= 7; dr++) {
            for (let dc = -1; dc <= 7; dc++) {
                const inOuter = dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6;
                const onBorder = dr === 0 || dr === 6 || dc === 0 || dc === 6;
                const inInner = dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4;
                setMod(r0 + dr, c0 + dc, (inOuter && (onBorder || inInner)) ? 1 : 0);
            }
        }
    };
    drawFinder(0, 0);
    drawFinder(0, size - 7);
    drawFinder(size - 7, 0);

    for (let i = 8; i < size - 8; i++) {
        setMod(6, i, i % 2 === 0 ? 1 : 0);
        setMod(i, 6, i % 2 === 0 ? 1 : 0);
    }
    setMod(size - 8, 8, 1);

    if (alignCoords.length === 2) {
        const [a, b] = alignCoords;
        for (let dr = -2; dr <= 2; dr++) {
            for (let dc = -2; dc <= 2; dc++) {
                const v = (Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0)) ? 1 : 0;
                setMod(b + dr, b + dc, v);
            }
        }
    }

    // Reserve format info cells
    for (let i = 0; i <= 8; i++) {
        if (i !== 6) { setMod(8, i, 0); setMod(i, 8, 0); }
    }
    for (let i = size - 8; i < size; i++) { setMod(8, i, 0); }
    for (let i = size - 7; i < size; i++) { setMod(i, 8, 0); }

    // 4. Place Data Bits + Mask 0: (r + c) % 2 === 0
    let bitIdx = 0;
    let dirUp = true;
    for (let col = size - 1; col > 0; col -= 2) {
        if (col === 6) col--;
        for (let i = 0; i < size; i++) {
            const r = dirUp ? (size - 1 - i) : i;
            for (let dc = 0; dc < 2; dc++) {
                const c = col - dc;
                if (!isFunc[r][c]) {
                    const bit = bitIdx < allBits.length ? allBits[bitIdx++] : 0;
                    mat[r][c] = ((r + c) % 2 === 0) ? (bit ^ 1) : bit;
                }
            }
        }
        dirUp = !dirUp;
    }

    // 5. Write Format Info (EC Level L = 01, Mask = 000 -> 111011111000100)
    const fmt = [1, 1, 1, 0, 1, 1, 1, 1, 1, 0, 0, 0, 1, 0, 0];
    for (let i = 0; i < 6; i++) setMod(8, i, fmt[i]);
    setMod(8, 7, fmt[6]); setMod(8, 8, fmt[7]); setMod(7, 8, fmt[8]);
    for (let i = 9; i < 15; i++) setMod(14 - i, 8, fmt[i]);
    for (let i = 0; i < 7; i++) setMod(size - 1 - i, 8, fmt[i]);
    for (let i = 7; i < 15; i++) setMod(8, size - 15 + i, fmt[i]);

    const quiet = 4;
    const total = size + quiet * 2;
    let rects = `<rect width="${total}" height="${total}" fill="#fff"/>`;
    for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
            if (mat[r][c] === 1) {
                rects += `<rect x="${c + quiet}" y="${r + quiet}" width="1" height="1" fill="#000"/>`;
            }
        }
    }
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${total} ${total}" width="${sizePx}" height="${sizePx}" shape-rendering="crispEdges">${rects}</svg>`;
};
