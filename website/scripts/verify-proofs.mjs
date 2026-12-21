const USDC = '0x036cbd53842c5426634e7929541ec2318f3dcf7e';
const TRANSFER_TOPIC = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';
const TXS = [
  ['x402.org', '0x7c399f1d14ca81a9b33de7847e09d07a7fa4329f3ba9e728fe6cf8838de5ef73'],
  ['PayAI', '0xa44198042227c782c559f3c723c23dc6dbab0720b477ed8f7d94f1eefb8e5817'],
  ['Circle', '0xc62ebb549de9733367a7c1fc4b3f504d704bd2b066345c5651a05e19a9ce0b26'],
];

for (const [label, hash] of TXS) {
  const r = await fetch('https://sepolia.base.org', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'eth_getTransactionReceipt', params: [hash] }),
  });
  const j = await r.json();
  const rec = j.result;
  if (!rec) throw new Error(`Missing receipt for ${label} ${hash}`);
  if (rec.status !== '0x1') throw new Error(`Non-success status ${rec.status} for ${label}`);
  const usdcTransfers = (rec.logs || []).filter(
    (l) => l.address.toLowerCase() === USDC && l.topics?.[0]?.toLowerCase() === TRANSFER_TOPIC
  );
  const values = usdcTransfers.map((l) => BigInt(l.data).toString());
  if (!values.includes('5000')) {
    throw new Error(`Expected 5000 USDC transfer in ${hash}, got ${values.join(',')}`);
  }
  console.log(`${label} | ${hash} | block=${parseInt(rec.blockNumber, 16)} | status=${rec.status} | value=${values.join(',')}`);
}
