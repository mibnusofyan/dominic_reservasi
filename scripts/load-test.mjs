#!/usr/bin/env node
/**
 * Uji beban ringan situs reservasi (rencana rewrite Fase 7): pencarian, halaman kamar, dan checkout.
 * Tanpa dependensi; cukup Node 20 atau lebih baru.
 *
 *   node scripts/load-test.mjs browse --bases=http://127.0.0.1:8000 --hotel-host=dominic.localhost --check-in=2027-02-01
 *   node scripts/load-test.mjs checkout --bases=http://127.0.0.1:8000 --hotel-host=dominic.localhost --room=12 \
 *       --check-in=2027-02-01 --members=beban%02d@dominic.test --count=20 --password=password
 *
 * Opsi:
 *   --bases        satu atau beberapa alamat server, dipisah koma; permintaan dibagi bergiliran (misalnya beberapa proses
 *                  `php artisan serve` di port berbeda, karena satu proses hanya melayani satu permintaan sekaligus)
 *   --hotel-host   host situs hotel yang diuji, dikirim sebagai header Host (lokal: dominic.localhost)
 *   --group-host   host situs grup untuk pencarian semua hotel (bawaan: localhost)
 *   --check-in     tanggal check-in yang dicari (Y-m-d); --nights jumlah malam (bawaan 1)
 *   browse:   --concurrency=1,4,8 (tingkat permintaan bersamaan) dan --requests=40 (permintaan per halaman per tingkat)
 *   checkout: --room (ID kamar), --members (pola email dengan %02d), --count (jumlah member), --password,
 *             --phone (bawaan 081234567890). Semua member mengirim checkout bersamaan untuk kamar dan malam yang sama.
 *
 * Checkout membuat booking sungguhan yang menunggu bayar: jalankan hanya di lokal atau staging dengan member uji, lalu
 * hapus booking itu sesudahnya.
 */
import http from 'node:http';
import https from 'node:https';
import { performance } from 'node:perf_hooks';

const [scenario, ...rest] = process.argv.slice(2);
const options = Object.fromEntries(rest.map((arg) => {
  const [key, ...value] = arg.replace(/^--/, '').split('=');
  return [key, value.join('=')];
}));
const bases = (options.bases ?? 'http://127.0.0.1:8000').split(',').map((base) => new URL(base));
const hotelHost = options['hotel-host'] ?? 'dominic.localhost';
const groupHost = options['group-host'] ?? 'localhost';
const checkIn = options['check-in'];
const nights = Number(options.nights ?? 1);
const agents = new Map(bases.map((base) => [base.href, new (base.protocol === 'https:' ? https : http).Agent({ keepAlive: true, maxSockets: 64 })]));

if (!['browse', 'checkout'].includes(scenario) || !checkIn) {
  console.error('Pakai: node scripts/load-test.mjs browse|checkout --check-in=Y-m-d [opsi lain di kepala berkas]');
  process.exit(2);
}

/** Satu pengunjung: kuki sesinya sendiri dan satu server tujuan. */
class Client {
  constructor(base, host) {
    this.base = base;
    this.host = host;
    this.cookies = new Map();
  }

  request(method, path, form = null) {
    const body = form === null ? null : new URLSearchParams(form).toString();
    const headers = {
      Host: this.base.port ? `${this.host}:${this.base.port}` : this.host,
      Accept: 'text/html',
      'User-Agent': 'dominic-load-test',
    };
    if (this.cookies.size > 0) headers.Cookie = [...this.cookies].map(([name, value]) => `${name}=${value}`).join('; ');
    if (body !== null) {
      headers['Content-Type'] = 'application/x-www-form-urlencoded';
      headers['Content-Length'] = Buffer.byteLength(body);
    }
    const started = performance.now();

    return new Promise((resolve, reject) => {
      const transport = this.base.protocol === 'https:' ? https : http;
      const req = transport.request({
        hostname: this.base.hostname, port: this.base.port, path, method, headers, agent: agents.get(this.base.href),
      }, (res) => {
        const chunks = [];
        res.on('data', (chunk) => chunks.push(chunk));
        res.on('end', () => {
          for (const cookie of res.headers['set-cookie'] ?? []) {
            const [pair] = cookie.split(';');
            const index = pair.indexOf('=');
            this.cookies.set(pair.slice(0, index).trim(), pair.slice(index + 1).trim());
          }
          resolve({ status: res.statusCode, location: res.headers.location ?? '', body: Buffer.concat(chunks).toString('utf8'), ms: performance.now() - started });
        });
      });
      req.on('error', reject);
      if (body !== null) req.write(body);
      req.end();
    });
  }
}

const stayQuery = new URLSearchParams({ check_in: checkIn, nights: String(nights), rooms: '1', guests: '2' }).toString();
const token = (html) => html.match(/name="_token" value="([^"]+)"/)?.[1] ?? null;
const decode = (text) => text.replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>');

/** Isian formulir yang ber-action ke path tertentu: input berikut nilainya, tanpa kotak centang yang tidak dicentang. */
function formFields(html, actionPath) {
  const form = [...html.matchAll(/<form\b[^>]*>[\s\S]*?<\/form>/g)].map((match) => match[0])
    .find((markup) => new RegExp(`action="[^"]*${actionPath}"`).test(markup) && /method="POST"/i.test(markup));
  if (!form) return null;
  const fields = {};
  for (const [tag] of form.matchAll(/<input\b[^>]*>/g)) {
    const name = tag.match(/\bname="([^"]+)"/)?.[1];
    const type = tag.match(/\btype="([^"]+)"/)?.[1] ?? 'text';
    if (!name || (['checkbox', 'radio'].includes(type) && !/\bchecked\b/.test(tag))) continue;
    fields[name] = decode(tag.match(/\bvalue="([^"]*)"/)?.[1] ?? '');
  }
  return fields;
}

function stats(samples) {
  const sorted = samples.map((sample) => sample.ms).sort((a, b) => a - b);
  const at = (p) => sorted[Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)] ?? 0;
  const statuses = {};
  for (const sample of samples) statuses[sample.status] = (statuses[sample.status] ?? 0) + 1;

  return { count: samples.length, p50: at(50), p95: at(95), max: sorted.at(-1) ?? 0, statuses };
}

/** Menjalankan `count` permintaan dengan `concurrency` pekerja; mengembalikan sampel dan lama totalnya. */
async function run(count, concurrency, makeRequest) {
  const samples = [];
  let next = 0;
  const started = performance.now();
  await Promise.all(Array.from({ length: concurrency }, async () => {
    while (next < count) {
      const index = next++;
      samples.push(await makeRequest(index));
    }
  }));

  return { samples, seconds: (performance.now() - started) / 1000 };
}

const ms = (value) => `${Math.round(value)} ms`.padStart(8);

async function browse() {
  const levels = (options.concurrency ?? '1,4,8').split(',').map(Number);
  const perPage = Number(options.requests ?? 40);
  const first = new Client(bases[0], hotelHost);
  const list = await first.request('GET', `/rooms?${stayQuery}`);
  const roomPath = list.body.match(/href="(?:https?:\/\/[^"/]+)?(\/rooms\/[^"?#]+)/)?.[1];
  if (list.status !== 200 || !roomPath) throw new Error(`daftar kamar tidak bisa dibaca (status ${list.status})`);

  const pages = [
    ['Cari kamar semua hotel', groupHost, `/search?${stayQuery}`],
    ['Beranda hotel', hotelHost, '/'],
    ['Daftar kamar + tanggal', hotelHost, `/rooms?${stayQuery}`],
    ['Detail kamar + tanggal', hotelHost, `${roomPath}?${stayQuery}`],
  ];
  console.log(`browse: ${bases.length} server, ${perPage} permintaan per halaman per tingkat, check-in ${checkIn}, ${nights} malam`);
  console.log(`${'Halaman'.padEnd(24)} ${'bersamaan'.padStart(9)} ${'p50'.padStart(8)} ${'p95'.padStart(8)} ${'maks'.padStart(8)} ${'per detik'.padStart(10)}  status`);
  for (const level of levels) {
    for (const [label, host, path] of pages) {
      const clients = bases.map((base) => new Client(base, host));
      const { samples, seconds } = await run(perPage, level, (index) => clients[index % clients.length].request('GET', path));
      const summary = stats(samples);
      console.log(`${label.padEnd(24)} ${String(level).padStart(9)} ${ms(summary.p50)} ${ms(summary.p95)} ${ms(summary.max)} ${(summary.count / seconds).toFixed(1).padStart(10)}  ${JSON.stringify(summary.statuses)}`);
    }
  }
}

async function checkout() {
  const room = options.room;
  const count = Number(options.count ?? 20);
  const pattern = options.members ?? 'beban%02d@dominic.test';
  const password = options.password ?? 'password';
  const phone = options.phone ?? '081234567890';
  if (!room) throw new Error('--room wajib untuk checkout');

  // Masuk satu per satu, lalu membuka halaman checkout masing-masing.
  const clients = [];
  for (let i = 1; i <= count; i++) {
    const client = new Client(bases[(i - 1) % bases.length], hotelHost);
    const email = pattern.replace('%02d', String(i).padStart(2, '0'));
    const login = await client.request('GET', '/login');
    const signedIn = await client.request('POST', '/login', { _token: token(login.body), email, password });
    if (signedIn.status !== 302 || signedIn.location.includes('/login')) throw new Error(`${email} gagal masuk (status ${signedIn.status})`);
    const page = await client.request('GET', `/checkout?room=${encodeURIComponent(room)}&${stayQuery}&extrabeds=0`);
    const fields = formFields(page.body, '/checkout');
    if (page.status !== 200 || fields === null) throw new Error(`${email}: formulir checkout tidak ada (status ${page.status})`);
    clients.push({ client, fields: { ...fields, guest_name: `Uji Beban ${i}`, phone } });
  }

  // Semua checkout dikirim bersamaan untuk kamar dan malam yang sama.
  const started = performance.now();
  const results = await Promise.all(clients.map(async ({ client, fields }) => {
    const response = await client.request('POST', '/checkout', fields);
    const outcome = response.status === 302 && response.location.includes('/payments/')
      ? 'berhasil'
      : (response.status === 302 && response.location.includes('/checkout') ? 'ditolak' : `galat ${response.status}`);

    return { ...response, outcome };
  }));
  const seconds = (performance.now() - started) / 1000;
  const outcomes = {};
  for (const result of results) outcomes[result.outcome] = (outcomes[result.outcome] ?? 0) + 1;
  const summary = stats(results);

  console.log(`checkout: ${count} member bersamaan di ${bases.length} server, kamar ${room}, check-in ${checkIn}, ${nights} malam`);
  console.log(`hasil ${JSON.stringify(outcomes)}; p50 ${Math.round(summary.p50)} ms, p95 ${Math.round(summary.p95)} ms, maks ${Math.round(summary.max)} ms; selesai dalam ${seconds.toFixed(2)} s`);
}

try {
  await (scenario === 'browse' ? browse() : checkout());
} catch (error) {
  console.error(`Gagal: ${error.message}`);
  process.exitCode = 1;
} finally {
  for (const agent of agents.values()) agent.destroy();
}
