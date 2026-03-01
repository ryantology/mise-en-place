const levels = { info: 'INFO ', warn: 'WARN ', error: 'ERROR' };

export function log(message, level = 'info') {
  const timestamp = new Date().toISOString().replace('T', ' ').slice(0, 19);
  const prefix = levels[level] || 'INFO ';
  process.stderr.write(`[${timestamp}] ${prefix} ${message}\n`);
}
