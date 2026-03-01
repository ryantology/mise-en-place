import 'dotenv/config';

const required = ['CLOUD_API_URL', 'CLOUD_WS_HOST', 'CLOUD_WS_PORT', 'CLOUD_WS_KEY', 'API_TOKEN', 'AGENT_ID', 'PRINTER_IP'];

for (const key of required) {
  if (!process.env[key]) {
    console.error(`Missing required environment variable: ${key}`);
    process.exit(1);
  }
}

export const config = {
  cloudApiUrl: process.env.CLOUD_API_URL.replace(/\/$/, ''),
  wsHost: process.env.CLOUD_WS_HOST,
  wsPort: parseInt(process.env.CLOUD_WS_PORT, 10),
  wsKey: process.env.CLOUD_WS_KEY,
  wsTls: process.env.CLOUD_WS_TLS === 'true',
  apiToken: process.env.API_TOKEN,
  agentId: parseInt(process.env.AGENT_ID, 10),
  printerIp: process.env.PRINTER_IP,
  printerPort: parseInt(process.env.PRINTER_PORT || '9100', 10),
};
