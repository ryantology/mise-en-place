import axios from 'axios';
import Pusher from 'pusher-js';
import { config } from './config.js';
import { log } from './logger.js';

const http = axios.create({
  baseURL: config.cloudApiUrl,
  headers: {
    Authorization: `Bearer ${config.apiToken}`,
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
  timeout: 15000,
});

/**
 * Report a job status update to the cloud API.
 */
export async function updateJobStatus(jobId, status, errorMessage = null) {
  try {
    await http.patch(`/jobs/${jobId}`, {
      status,
      error_message: errorMessage,
    });
    log(`Job #${jobId} status updated to: ${status}`);
  } catch (err) {
    // TODO: Add retry with backoff for transient failures — if the print
    // succeeded but this call fails, the job will be stuck in 'sent' forever.
    log(`Failed to update job #${jobId} status: ${err.message}`, 'error');
  }
}

/**
 * Connect to the Reverb WebSocket server and subscribe to the agent's
 * private channel. Returns a promise that resolves with the Pusher instance.
 */
export function connectWebSocket(onJob) {
  const pusher = new Pusher(config.wsKey, {
    wsHost: config.wsHost,
    wsPort: config.wsPort,
    wssPort: config.wsPort,
    forceTLS: config.wsTls,
    enabledTransports: [config.wsTls ? 'wss' : 'ws'],
    disabledTransports: ['sockjs'],
    authEndpoint: `${config.cloudApiUrl}/broadcasting/auth`,
    auth: {
      headers: {
        Authorization: `Bearer ${config.apiToken}`,
      },
    },
  });

  pusher.connection.bind('connected', () => {
    log('WebSocket connected');
  });

  pusher.connection.bind('disconnected', () => {
    log('WebSocket disconnected — will auto-reconnect', 'warn');
  });

  pusher.connection.bind('error', (err) => {
    log(`WebSocket error: ${err.message || JSON.stringify(err)}`, 'error');
  });

  const channel = pusher.subscribe(`private-agent.${config.agentId}`);

  channel.bind('subscription_succeeded', () => {
    log(`Subscribed to channel: private-agent.${config.agentId}`);
  });

  channel.bind('subscription_error', (err) => {
    log(`Channel subscription error: ${JSON.stringify(err)}`, 'error');
  });

  // Listen for print job events.
  // Laravel broadcasts event class name as the event name.
  channel.bind('App\\Events\\PrintJobCreated', (data) => {
    log(`Received print job #${data.job.id} for: ${data.job.recipe.title}`);
    onJob(data.job);
  });

  return pusher;
}
