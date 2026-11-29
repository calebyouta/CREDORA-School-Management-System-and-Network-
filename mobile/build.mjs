// Builds the CREDORA Android apps and publishes them to ../downloads for the website's update channel.
// Usage: node build.mjs [parent|teacher|connect ...]   (no argument = all three)
// Before releasing an update: raise "version" and "build" for that app in apps.json.
import { execFileSync, spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, readFileSync, writeFileSync, rmSync, statSync, copyFileSync } from 'node:fs';
import { createHash, randomBytes } from 'node:crypto';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = dirname(fileURLToPath(import.meta.url));
const cfg = JSON.parse(readFileSync(join(ROOT, 'apps.json'), 'utf8'));
const only = process.argv.slice(2);
const keys = only.length ? only : Object.keys(cfg.apps);
const PUBLISH = join(ROOT, cfg.publishDir);
const SDK = process.env.ANDROID_HOME || process.env.ANDROID_SDK_ROOT || join(process.env.LOCALAPPDATA || '', 'Android', 'Sdk');
const JAVA_HOME = process.env.CREDORA_JAVA_HOME || process.env.JAVA_HOME;
const LETTERS = { parent: 'P', teacher: 'T', connect: 'C' };
const win = process.platform === 'win32';

const log = m => console.log(`\x1b[36m[credora]\x1b[0m ${m}`);
function run(cmd, args, cwd, env = {}) {
  // .cmd/.bat need a shell on Windows; everything else runs directly so paths with spaces stay intact
  const shell = win && /\.(cmd|bat)$/i.test(cmd);
  if (shell && /\s/.test(cmd)) cmd = `"${cmd}"`;
  const r = spawnSync(cmd, args, { cwd, stdio: 'inherit', shell, env: { ...process.env, ANDROID_HOME: SDK, JAVA_HOME, ...env } });
  if (r.status !== 0) throw new Error(`${cmd} ${args.join(' ')} failed (${r.status})`);
}
const sub = (file, from, to) => { const s = readFileSync(file, 'utf8'); const out = s.replace(from, to); writeFileSync(file, out); return out !== s; };

// ---- release signing key (one per organisation; every app update must be signed with it) ----
const KS_DIR = join(ROOT, 'keystore');
const KS = join(KS_DIR, 'credora-release.jks');
const KS_PROPS = join(KS_DIR, 'keystore.properties');
if (!existsSync(KS)) {
  mkdirSync(KS_DIR, { recursive: true });
  const pass = randomBytes(18).toString('base64url');
  log('Creating release signing key mobile/keystore/credora-release.jks — BACK IT UP: without it installed apps can never be updated.');
  run(join(JAVA_HOME, 'bin', 'keytool'), ['-genkeypair', '-v', '-keystore', KS, '-alias', 'credora', '-keyalg', 'RSA', '-keysize', '2048', '-validity', '10000',
    '-storepass', pass, '-keypass', pass, '-dname', 'CN=CREDORA, OU=Mobile, O=CodeRoot Technologies, L=Yaounde, C=CM'], ROOT);
  writeFileSync(KS_PROPS, `storeFile=${KS.replace(/\\/g, '/')}\nstorePassword=${pass}\nkeyAlias=credora\nkeyPassword=${pass}\n`);
}

const manifestPath = join(PUBLISH, 'apps.json');
mkdirSync(PUBLISH, { recursive: true });
const published = existsSync(manifestPath) ? JSON.parse(readFileSync(manifestPath, 'utf8')) : { apps: {} };

for (const key of keys) {
  const app = cfg.apps[key];
  if (!app) throw new Error(`Unknown app "${key}"`);
  const dir = join(ROOT, 'apps', key);
  const server = new URL(cfg.server);
  log(`${app.name} ${app.version} (build ${app.build}) → ${cfg.server}`);
  mkdirSync(dir, { recursive: true });

  // 1. Web assets: shared launcher + this app's config
  const www = join(dir, 'www');
  rmSync(www, { recursive: true, force: true });
  cpSync(join(ROOT, 'www-src'), www, { recursive: true });
  writeFileSync(join(www, 'config.js'), 'window.CREDORA_APP = ' + JSON.stringify({
    key, name: app.name, version: app.version, build: app.build, server: cfg.server.replace(/\/+$/, ''), entry: app.entry, audience: app.audience
  }, null, 2) + ';\n');

  // 2. Capacitor config
  writeFileSync(join(dir, 'capacitor.config.json'), JSON.stringify({
    appId: app.id,
    appName: app.name,
    webDir: 'www',
    appendUserAgent: `CredoraApp/${key}/${app.version} (${app.build})`,
    server: { androidScheme: 'https', cleartext: server.protocol === 'http:', allowNavigation: [server.hostname], errorPath: 'offline.html' },
    android: { allowMixedContent: false, captureInput: true },
    plugins: { CapacitorHttp: { enabled: true }, SystemBars: { insetsHandling: 'native' }, PushNotifications: { presentationOptions: ['badge', 'sound', 'alert'] } }
  }, null, 2));
  // Push notifications (Firebase Cloud Messaging) are included only when mobile/google-services.json exists
  const gservices = join(ROOT, 'google-services.json');
  const push = existsSync(gservices);
  writeFileSync(join(dir, 'package.json'), JSON.stringify({ name: `credora-${key}`, private: true, version: app.version, dependencies: push ? { '@capacitor/push-notifications': '^8.1.3' } : {} }, null, 2));
  log(push ? 'Push notifications: on (google-services.json found)' : 'Push notifications: off — add mobile/google-services.json from Firebase to enable');

  // 3. Native project
  const cap = join(ROOT, 'node_modules', '.bin', win ? 'cap.cmd' : 'cap');
  if (!existsSync(join(dir, 'android'))) run(cap, ['add', 'android'], dir);
  run(cap, ['sync', 'android'], dir);

  const android = join(dir, 'android');
  const appDir = join(android, 'app');
  if (push) copyFileSync(gservices, join(appDir, 'google-services.json'));
  else rmSync(join(appDir, 'google-services.json'), { force: true });
  const res = join(appDir, 'src', 'main', 'res');
  writeFileSync(join(android, 'local.properties'), `sdk.dir=${SDK.replace(/\\/g, '/')}\n`);

  // versionCode / versionName + release signing
  const gradle = join(appDir, 'build.gradle');
  sub(gradle, /versionCode \d+/, `versionCode ${app.build}`);
  sub(gradle, /versionName "[^"]*"/, `versionName "${app.version}"`);
  let g = readFileSync(gradle, 'utf8');
  if (!g.includes('credoraSigning')) {
    g = g.replace(/android \{/, `def credoraKs = new Properties()
def credoraKsFile = file("${KS_PROPS.replace(/\\/g, '/')}")
if (credoraKsFile.exists()) credoraKsFile.withInputStream { credoraKs.load(it) }

android {
    signingConfigs {
        credoraSigning {
            storeFile file(credoraKs['storeFile'])
            storePassword credoraKs['storePassword']
            keyAlias credoraKs['keyAlias']
            keyPassword credoraKs['keyPassword']
        }
    }`);
    g = g.replace(/release \{/, 'release {\n            signingConfig signingConfigs.credoraSigning');
    writeFileSync(gradle, g);
  }

  // Manifest: cleartext for http test servers, legacy storage permission for downloads on Android ≤ 9
  const manifest = join(appDir, 'src', 'main', 'AndroidManifest.xml');
  let m = readFileSync(manifest, 'utf8');
  m = m.replace(/\s+android:usesCleartextTraffic="[^"]*"/, '');
  if (server.protocol === 'http:') m = m.replace('<application', '<application\n        android:usesCleartextTraffic="true"');
  if (!m.includes('WRITE_EXTERNAL_STORAGE')) m = m.replace('</manifest>', '    <uses-permission android:name="android.permission.WRITE_EXTERNAL_STORAGE" android:maxSdkVersion="28" />\n</manifest>');
  writeFileSync(manifest, m);

  // MainActivity: downloads + back button
  const pkgPath = join(appDir, 'src', 'main', 'java', ...app.id.split('.'));
  mkdirSync(pkgPath, { recursive: true });
  writeFileSync(join(pkgPath, 'MainActivity.java'), readFileSync(join(ROOT, 'tools', 'MainActivity.java.tpl'), 'utf8').replace('__PACKAGE__', app.id));

  // Launch theme colours: dark navy behind the splash and system bars
  const colors = join(res, 'values', 'credora_colors.xml');
  writeFileSync(colors, '<?xml version="1.0" encoding="utf-8"?>\n<resources>\n    <color name="credora_navy">#050816</color>\n</resources>\n');

  // Icons + splash
  execFileSync('powershell', ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', join(ROOT, 'tools', 'icons.ps1'),
    '-Logo', join(ROOT, 'www-src', 'img', 'logo.png'), '-Res', res, '-Badge', app.iconBg, '-Letter', LETTERS[key] || key[0].toUpperCase()], { stdio: 'inherit' });

  // 4. Build signed release APK
  run(join(android, win ? 'gradlew.bat' : 'gradlew'), ['assembleRelease', '--no-daemon', '-q'], android);
  const apk = join(appDir, 'build', 'outputs', 'apk', 'release', 'app-release.apk');
  if (!existsSync(apk)) throw new Error('APK not produced: ' + apk);

  // 5. Publish to the website's update channel
  const file = `credora-${key}.apk`;
  copyFileSync(apk, join(PUBLISH, file));
  const buf = readFileSync(join(PUBLISH, file));
  const prev = published.apps[key] || {};
  published.apps[key] = {
    name: app.name, id: app.id, version: app.version, build: app.build, file,
    size: statSync(join(PUBLISH, file)).size, sha256: createHash('sha256').update(buf).digest('hex'),
    released: new Date().toISOString(), notes: app.notes || '',
    min_build: prev.min_build ?? 1  // raise by hand in downloads/apps.json to force an update
  };
  writeFileSync(manifestPath, JSON.stringify(published, null, 2));
  log(`Published downloads/${file} (${(buf.length / 1048576).toFixed(1)} MB)`);
}
log('Done.');
