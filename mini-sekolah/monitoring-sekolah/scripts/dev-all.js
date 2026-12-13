import concurrently from 'concurrently';
import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const server = path.join(root, 'static', 'server');
const envPath = path.join(server, '.env');
const env = fs.existsSync(envPath) ? fs.readFileSync(envPath, 'utf8') : '';
const appPort = env.match(/^APP_PORT=(.+)$/m)?.[1]?.trim() || '8001';

const processes = [
  {
    command: 'node node_modules/vite/bin/vite.js --config vite.frontend.config.js --port 5174',
    name: 'frontend',
    prefixColor: 'blue',
  },
  {
    command: `cd static/server && php artisan serve --host=127.0.0.1 --port=${appPort}`,
    name: 'laravel',
    prefixColor: 'red',
  },
];

concurrently(processes, {
  killOthersOn: ['failure'],
  prefix: 'name',
}).result.catch(() => (process.exitCode = 1));
