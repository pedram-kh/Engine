import { execSync } from 'node:child_process'
import { closeSync, ftruncateSync, mkdirSync, openSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

/**
 * PL-6X.1 checks, global setup. THROWAWAY DATABASE ONLY: it refuses the databases named `catalyst` and `catalyst_demo`, prints the name it
 * works in, then runs `migrate:fresh` and seeds `Pl6x1WalkSeeder` there (which runs the PL-6.3 walk first and switches its flags on).
 */
const DB = process.env.DB_DATABASE ?? 'pl6x1_e2e'

export default async function globalSetup(): Promise<void> {
  if (DB === 'catalyst' || DB === 'catalyst_demo')
    throw new Error(`Refusing to run migrate:fresh against the database named "${DB}".`)
  if (!process.env.TEST_HELPERS_TOKEN)
    throw new Error(
      'TEST_HELPERS_TOKEN is required (locally: export TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me).',
    )
  console.log(`[pl6x1 e2e] database: ${DB}`)
  const cwd = fileURLToPath(new URL('../../../api', import.meta.url))
  const env = {
    ...process.env,
    APP_ENV: 'local',
    CACHE_STORE: 'array',
    DB_DATABASE: DB,
    // Uploads need a real object store (MinIO): a browser upload cannot work on the local disk. AWS_* come from the caller.
    MEDIA_DISK_DRIVER: 's3',
    AWS_USE_PATH_STYLE_ENDPOINT: 'true',
    BCRYPT_ROUNDS: '4',
  }
  console.log(`[pl6x1 e2e] migrate:fresh on ${DB}`)
  execSync('php artisan migrate:fresh --force', { cwd, stdio: 'inherit', env })
  console.log(`[pl6x1 e2e] seeding Pl6x1WalkSeeder on ${DB}`)
  execSync("php artisan db:seed --class='Database\\Seeders\\Pl6x1WalkSeeder' --force", {
    cwd,
    stdio: 'inherit',
    env,
  })

  mkdirSync('/tmp/pl6x1', { recursive: true })
  writeFileSync(
    '/tmp/pl6x1/ids.php',
    `<?php
$a = \\App\\Modules\\Agencies\\Models\\Agency::query()->where('slug', 'pl32-walk-agency-a')->firstOrFail();
$b = \\App\\Modules\\Brands\\Models\\Brand::query()->where('agency_id', $a->id)->get()->keyBy('name');
$w = \\App\\Modules\\Waves\\Models\\Wave::query()->get()->keyBy('name');
$cr = \\App\\Modules\\Creators\\Models\\Creator::query()->withoutGlobalScopes()->get()->mapWithKeys(fn ($x) => [explode(' ', (string) $x->display_name)[0] => $x->ulid]);
echo 'IDS='.json_encode(['agency' => $a->ulid, 'bolt' => $b['Bolt Food']->ulid, 'snacks' => $b['Bolt Snacks']->ulid, 'wave' => $w['Scripts Wave 1']->ulid, 'wave2' => $w['Scripts Wave 2']->ulid, 'creators' => $cr]).PHP_EOL;
`,
  )
  const out = execSync(`php artisan tinker --execute="include '/tmp/pl6x1/ids.php';"`, {
    cwd,
    env,
    encoding: 'utf8',
  })
  const line = out.split('\n').find((l) => l.startsWith('IDS='))
  if (line === undefined) throw new Error('could not read the seeded ids')
  writeFileSync('/tmp/pl6x1/ids.json', line.slice(4))

  // A real ZIP (one stored entry of 20 MiB of zeros): the type is decided by the bytes, and it goes up in two parts of the 16 MiB size.
  writeFileSync('/tmp/pl6x1/big.zip', storedZip('zeros.bin', Buffer.alloc(20 * 1024 * 1024)))
  // 300 MiB and one byte for the refusal: a sparse file (it takes no room on disk and is never read, the page refuses it by its size).
  const sparse = openSync('/tmp/pl6x1/too-big.zip', 'w')
  ftruncateSync(sparse, 300 * 1024 * 1024 + 1)
  closeSync(sparse)
}

function crc32(data: Buffer): number {
  let crc = 0xffffffff
  const table = new Uint32Array(256).map((_, n) => {
    let c = n
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1
    return c >>> 0
  })
  for (const byte of data) crc = table[(crc ^ byte) & 0xff]! ^ (crc >>> 8)
  return (crc ^ 0xffffffff) >>> 0
}

function storedZip(name: string, data: Buffer): Buffer {
  const n = Buffer.from(name)
  const crc = crc32(data)
  const local = Buffer.alloc(30)
  local.writeUInt32LE(0x04034b50, 0)
  local.writeUInt16LE(20, 4)
  local.writeUInt32LE(crc, 14)
  local.writeUInt32LE(data.length, 18)
  local.writeUInt32LE(data.length, 22)
  local.writeUInt16LE(n.length, 26)
  const central = Buffer.alloc(46)
  central.writeUInt32LE(0x02014b50, 0)
  central.writeUInt16LE(20, 4)
  central.writeUInt16LE(20, 6)
  central.writeUInt32LE(crc, 16)
  central.writeUInt32LE(data.length, 20)
  central.writeUInt32LE(data.length, 24)
  central.writeUInt16LE(n.length, 28)
  const offset = local.length + n.length + data.length
  const end = Buffer.alloc(22)
  end.writeUInt32LE(0x06054b50, 0)
  end.writeUInt16LE(1, 8)
  end.writeUInt16LE(1, 10)
  end.writeUInt32LE(central.length + n.length, 12)
  end.writeUInt32LE(offset, 16)
  return Buffer.concat([local, n, data, central, n, end])
}
