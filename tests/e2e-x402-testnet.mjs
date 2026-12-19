import fs from 'node:fs';
import path from 'node:path';
import { privateKeyToAccount } from 'viem/accounts';
import { wrapFetchWithPaymentFromConfig } from '@x402/fetch';
import { ExactEvmScheme } from '@x402/evm/exact/client';
import { decodePaymentRequiredHeader, decodePaymentResponseHeader, encodePaymentSignatureHeader } from '@x402/core/http';

const TARGET_URL = process.env.E2E_URL || 'http://localhost:8080/hello-ai/';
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

// 4. Concurrency test: two simultaneous identical PAYMENT-SIGNATURE requests -> exactly one 200 and one 402
const r402 = await fetch(TARGET_URL, { headers: { 'User-Agent': 'GPTBot/1.0' } });
const reqDecoded = decodePaymentRequiredHeader(r402.headers.get('PAYMENT-REQUIRED'));
const scheme = new ExactEvmScheme(account);
const payloadObj = await scheme.createPaymentPayload(2, reqDecoded.accepts[0]);
const concurrentSig = encodePaymentSignatureHeader({
  ...payloadObj,
  accepted: reqDecoded.accepts[0],
  resource: reqDecoded.resource,
});

const [c1, c2] = await Promise.all([
  fetch(TARGET_URL, { headers: { 'User-Agent': 'GPTBot/1.0', 'PAYMENT-SIGNATURE': concurrentSig } }),
  fetch(TARGET_URL, { headers: { 'User-Agent': 'GPTBot/1.0', 'PAYMENT-SIGNATURE': concurrentSig } }),
]);
const statuses = [c1.status, c2.status].sort((a, b) => a - b);
let cTx = '';
if (statuses[0] === 200 && statuses[1] === 402) {
  const winner = c1.status === 200 ? c1 : c2;
  const cReceipt = decodePaymentResponseHeader(winner.headers.get('PAYMENT-RESPONSE'));
  cTx = cReceipt.transaction || cReceipt.txHash || '';
  console.log(`4) Concurrent identical PAYMENT-SIGNATURE -> statuses [${c1.status}, ${c2.status}] (1 settled, 1 rejected)`);
} else if (statuses[0] === 200 && statuses[1] === 200) {
  const rA = decodePaymentResponseHeader(c1.headers.get('PAYMENT-RESPONSE'));
  const rB = decodePaymentResponseHeader(c2.headers.get('PAYMENT-RESPONSE'));
  const txA = rA.transaction || rA.txHash || '';
  const txB = rB.transaction || rB.txHash || '';
  if (!txA || txA !== txB) {
    console.error(`Concurrency test FAILED: double settlement (${txA} vs ${txB})`);
    process.exit(1);
  }
  cTx = txA;
  console.log(`4) Concurrent identical PAYMENT-SIGNATURE -> statuses [200, 200] with identical tx=${cTx} (1 settled, 1 idempotent re-delivery)`);
} else {
  console.error(`Concurrency test FAILED: unexpected statuses [${statuses.join(', ')}]`);
  process.exit(1);
}
console.log(`CONCURRENT_TX_HASH=${cTx}`);
console.log(`CONCURRENT_EXPLORER=https://sepolia.basescan.org/tx/${cTx}`);
