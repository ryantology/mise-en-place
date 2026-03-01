#!/usr/bin/env node

import { config } from './src/config.js';
import { connectWebSocket, updateJobStatus } from './src/cloud-client.js';
import { printJob } from './src/receipt-printer.js';
import { log } from './src/logger.js';

log('Mise En Place Print Agent starting...');
log(`Printer: ${config.printerIp}:${config.printerPort}`);
log(`Cloud: ${config.wsHost}:${config.wsPort}`);

// Job queue — processes one print job at a time
let processing = false;
const queue = [];

async function processQueue() {
  if (processing || queue.length === 0) return;

  processing = true;
  const job = queue.shift();

  try {
    // Mark job as received by agent
    await updateJobStatus(job.id, 'sent');

    // Print the receipt
    await printJob(job.recipe, job.section);

    // Mark job as completed
    await updateJobStatus(job.id, 'completed');
    log(`Job #${job.id} completed successfully`);
  } catch (err) {
    log(`Job #${job.id} failed: ${err.message}`, 'error');
    await updateJobStatus(job.id, 'failed', err.message);
  } finally {
    processing = false;
    processQueue();
  }
}

function onJob(job) {
  queue.push(job);
  log(`Job #${job.id} queued (${queue.length} in queue)`);
  processQueue();
}

// Connect to the cloud via WebSocket
const pusher = connectWebSocket(onJob);

// Graceful shutdown
function shutdown() {
  log('Shutting down...');
  pusher.disconnect();
  process.exit(0);
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
