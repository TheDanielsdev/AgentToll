import fs from 'node:fs';
import path from 'node:path';
import { generatePrivateKey, privateKeyToAccount } from 'viem/accounts';

const envPath = path.resolve(process.cwd(), '.env.test');
if (fs.existsSync(envPath)) {
  const existing = fs.readFileSync(envPath, 'utf8');
  const match = existing.match(/^TEST_AGENT_ADDRESS=(0x[a-fA-F0-9]{40})$/m);
  if (match) {
    console.log(match[1]);
    process.exit(0);
  }
}

const privateKey = generatePrivateKey();
const account = privateKeyToAccount(privateKey);

const content = [
  '# Throwaway TESTNET-ONLY agent wallet (Base Sepolia). Never reuse on mainnet.',
  `TEST_AGENT_ADDRESS=${account.address}`,
  `TEST_AGENT_PRIVATE_KEY=${privateKey}`,
  '',
].join('\n');

fs.writeFileSync(envPath, content, { mode: 0o600 });
console.log(account.address);
