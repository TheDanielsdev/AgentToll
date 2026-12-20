import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { privateKeyToAccount } from 'viem/accounts';
import { wrapFetchWithPaymentFromConfig } from '@x402/fetch';
import { ExactEvmScheme } from '@x402/evm/exact/client';
import { decodePaymentRequiredHeader, decodePaymentResponseHeader, encodePaymentSignatureHeader } from '@x402/core/http';

const TARGET_URL = process.env.E2E_URL || 'http://localhost:8080/hello-ai/';
const SECOND_URL = process.env.E2E_SECOND_URL || 'http://localhost:8080/hello-ai-two/';
const ENV_PATH = path.resolve(process.cwd(), '.env.test');

if (!fs.existsSync(ENV_PATH)) {
  console.error('Missing .env.test file with TEST_AGENT_PRIVATE_KEY.');
  process.exit(1);
}

const envText = fs.readFileSync(ENV_PATH, 'utf8');
const keyMatch = envText.match(/^TEST_AGENT_PRIVATE_KEY=(0x[a-fA-F0-9]{64})$/m);
if (!keyMatch) {
  console.error('TEST_AGENT_PRIVATE_KEY not found in .env.test.');
  process.exit(1);
}

const account = privateKeyToAccount(keyMatch[1]);
console.log(`Agent public address: ${account.address}`);
console.log(`Target URL: ${TARGET_URL}`);
console.log(`Second URL: ${SECOND_URL}`);

// 1. Probe initial 402 challenge directly to assert PAYMENT-REQUIRED header
const r1 = await fetch(TARGET_URL, { headers: { 'User-Agent': 'GPTBot/1.0' } });
if (r1.status !== 402) {
  console.error(`Expected HTTP 402 on initial request, got HTTP ${r1.status}`);
  process.exit(1);
}
const prHeader = r1.headers.get('PAYMENT-REQUIRED');
if (!prHeader) {
  console.error('Missing PAYMENT-REQUIRED header on 402 response');
  process.exit(1);
}
const decodedReq = decodePaymentRequiredHeader(prHeader);
console.log(`1) Initial request -> HTTP ${r1.status}, x402Version=${decodedReq.x402Version}, network=${decodedReq.accepts?.[0]?.network}, amount=${decodedReq.accepts?.[0]?.amount}`);

// 2. Use UNMODIFIED official @x402/fetch + @x402/evm client to pay and fetch content
let capturedPaymentSig = null;
const spyFetch = async (input, init = {}) => {
  const reqHeaders = input instanceof Request ? input.headers : new Headers(init.headers || {});
  const initHeaders = new Headers(init.headers || {});
  const sig = reqHeaders.get('PAYMENT-SIGNATURE') || initHeaders.get('PAYMENT-SIGNATURE');
  if (sig) {
    capturedPaymentSig = sig;
  }
  return fetch(input, init);
};

const fetchWithPay = wrapFetchWithPaymentFromConfig(spyFetch, {
  schemes: [
    {
      network: 'eip155:84532',
      client: new ExactEvmScheme(account),
    },
  ],
});

const r2 = await fetchWithPay(TARGET_URL, {
  headers: { 'User-Agent': 'GPTBot/1.0' },
});

if (r2.status !== 200) {
  const errBody = await r2.text();
  console.error(`Expected HTTP 200 after payment, got HTTP ${r2.status}: ${errBody.slice(0, 400)}`);
  process.exit(1);
}

const payRespHeader = r2.headers.get('PAYMENT-RESPONSE');
if (!payRespHeader) {
  console.error('Missing PAYMENT-RESPONSE receipt header on 200 response');
  process.exit(1);
}
const receipt = decodePaymentResponseHeader(payRespHeader);
const body = await r2.text();
if (!body.includes('This is the paid article body')) {
  console.error('200 response did not contain expected post content');
  process.exit(1);
}

const txHash = receipt.transaction || receipt.txHash || '';
console.log(`2) Paid retry -> HTTP ${r2.status}, content unlocked, tx=${txHash}`);

// 3. Assert same-resource retry is idempotent (200 + original PAYMENT-RESPONSE)
const r3 = await fetch(TARGET_URL, {
  headers: {
    'User-Agent': 'GPTBot/1.0',
    'PAYMENT-SIGNATURE': capturedPaymentSig,
  },
});
if (r3.status !== 200 || !r3.headers.get('PAYMENT-RESPONSE')) {
  console.error(`Expected idempotent HTTP 200 + PAYMENT-RESPONSE on same-resource retry, got HTTP ${r3.status}`);
  process.exit(1);
}
console.log(`3) Same-resource retry -> HTTP ${r3.status} (idempotent re-delivery with original receipt)`);
console.log(`TX_HASH=${txHash}`);
console.log(`EXPLORER=https://sepolia.basescan.org/tx/${txHash}`);

// 4. Concurrency test: 10 simultaneous identical PAYMENT-SIGNATURE requests on TARGET_URL
//    AND 5 simultaneous requests on SECOND_URL with the SAME proof.
const r402 = await fetch(TARGET_URL, { headers: { 'User-Agent': 'GPTBot/1.0' } });
const reqDecoded = decodePaymentRequiredHeader(r402.headers.get('PAYMENT-REQUIRED'));
const scheme = new ExactEvmScheme(account);
const payloadObj = await scheme.createPaymentPayload(2, reqDecoded.accepts[0]);
const concurrentSig = encodePaymentSignatureHeader({
  ...payloadObj,
  accepted: reqDecoded.accepts[0],
  resource: reqDecoded.resource,
});
const concurrentProofHash = crypto.createHash('sha256').update(`x402|${concurrentSig}`).digest('hex');

const sameReqs = Array.from({ length: 10 }, () =>
  fetch(TARGET_URL, { headers: { 'User-Agent': 'GPTBot/1.0', 'PAYMENT-SIGNATURE': concurrentSig } })
);
const diffReqs = Array.from({ length: 5 }, () =>
  fetch(SECOND_URL, { headers: { 'User-Agent': 'GPTBot/1.0', 'PAYMENT-SIGNATURE': concurrentSig } })
);

const allResponses = await Promise.all([...sameReqs, ...diffReqs]);
const sameRes = allResponses.slice(0, 10);
const diffRes = allResponses.slice(10);

const sameResults = await Promise.all(
  sameRes.map(async (res) => ({
    status: res.status,
    paymentRequired: res.headers.get('PAYMENT-REQUIRED'),
    retryAfter: res.headers.get('Retry-After'),
    cacheControl: res.headers.get('Cache-Control'),
    receipt: res.headers.get('PAYMENT-RESPONSE') ? decodePaymentResponseHeader(res.headers.get('PAYMENT-RESPONSE')) : null,
    text: await res.text(),
  }))
);
const diffResults = await Promise.all(
  diffRes.map(async (res) => ({
    status: res.status,
    text: await res.text(),
  }))
);

// Invariant A: All 5 different-resource requests MUST be rejected (402) and never contain paid body
for (const dr of diffResults) {
  if (dr.status !== 402 || dr.text.includes('second paid article body')) {
    console.error(`Different-resource reuse was NOT rejected properly: status=${dr.status}`);
    process.exit(1);
  }
}

// Invariant B: On same resource, exactly 1 succeeds with 200 and 9 receive 409 in-progress (not 402) with Retry-After & no PAYMENT-REQUIRED
const okResults = sameResults.filter((r) => r.status === 200);
const inFlightResults = sameResults.filter((r) => r.status === 409);
if (okResults.length !== 1 || inFlightResults.length !== 9) {
  console.error(`Unexpected same-resource statuses: ${sameResults.map((r) => r.status).join(', ')}`);
  process.exit(1);
}
for (const ir of inFlightResults) {
  if (ir.text.includes('This is the paid article body')) {
    console.error('In-flight 409 response leaked article content!');
    process.exit(1);
  }
  if (ir.paymentRequired !== null) {
    console.error('In-flight 409 response must NOT include PAYMENT-REQUIRED!');
    process.exit(1);
  }
  if (!ir.retryAfter || !(ir.cacheControl || '').includes('no-store')) {
    console.error(`In-flight 409 missing Retry-After or no-store: Retry-After=${ir.retryAfter}, Cache-Control=${ir.cacheControl}`);
    process.exit(1);
  }
}

// Invariant C: Retrying after settlement yields idempotent 200
const retryAfterSettle = await fetch(TARGET_URL, {
  headers: { 'User-Agent': 'GPTBot/1.0', 'PAYMENT-SIGNATURE': concurrentSig },
});
if (retryAfterSettle.status !== 200) {
  console.error(`Expected idempotent 200 after settlement, got ${retryAfterSettle.status}`);
  process.exit(1);
}

const txSet = new Set(okResults.map((r) => r.receipt?.transaction || r.receipt?.txHash || ''));
if (txSet.size !== 1 || txSet.has('')) {
  console.error(`Double settlement or missing txHash detected: ${Array.from(txSet).join(', ')}`);
  process.exit(1);
}
const cTx = Array.from(txSet)[0];
console.log(`4) 10x same-resource concurrent -> [${okResults.length} x 200, ${inFlightResults.length} x 409], 5x different-resource -> [5 x 402], post-settle retry -> 200`);
console.log(`CONCURRENT_PROOF_HASH=${concurrentProofHash}`);
console.log(`CONCURRENT_TX_HASH=${cTx}`);
console.log(`CONCURRENT_EXPLORER=https://sepolia.basescan.org/tx/${cTx}`);
