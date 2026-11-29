const assert = require('node:assert/strict');
const { test } = require('node:test');
const vm = require('node:vm');

const root = process.env.NAVESTAR_QA_URL;
const pilots = [process.env.NAVESTAR_QA_PILOT_A, process.env.NAVESTAR_QA_PILOT_B];
const password = process.env.NAVESTAR_QA_PASSWORD;

async function login(username) {
  const cookies = new Map();
  async function request(path, options = {}) {
    const cookie = Array.from(cookies, ([key, value]) => key + '=' + value).join('; ');
    const response = await fetch(new URL(path, root), {
      ...options, redirect: 'manual', headers: { ...options.headers, Cookie: cookie }
    });
    for (const header of response.headers.getSetCookie()) {
      const [key, value] = header.split(';', 1)[0].split('=');
      cookies.set(key, value);
    }
    return response;
  }

  const form = await (await request('login.php')).text();
  const csrf = form.match(/name="csrf_token" value="([^"]+)"/)[1];
  const result = await request('login.php', {
    method: 'POST',
    body: new URLSearchParams({ mode: 'login', csrf_token: csrf, username, password })
  });
  assert.equal(result.status, 302, 'Login deve abrir o cockpit');

  const page = await request('index.php');
  assert.equal(page.status, 200);
  const html = await page.text();
  for (const match of html.matchAll(/<script(?:\s[^>]*)?>([\s\S]*?)<\/script>/g)) new vm.Script(match[1]);
  const token = html.match(/name="csrf-token" content="([^"]+)"/)[1];
  return {
    request,
    post: (path, body) => request(path, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify(body)
    })
  };
}

test('two isolated pilots share a planar position in multiplayer', {
  skip: !root || !pilots.every(Boolean) || !password
}, async () => {
  const first = await login(pilots[0]);
  const second = await login(pilots[1]);
  const startingStateResponse = await first.request('multiplayer-api.php?action=state');
  assert.equal(startingStateResponse.status, 200);
  const startingState = await startingStateResponse.json();
  const targetX = startingState.stationId ? Number(startingState.x) : Number(startingState.x) + (Number(startingState.x) >= 0 ? -5 : 5);
  const targetZ = startingState.stationId ? Number(startingState.z) : Number(startingState.z) + (Number(startingState.z) >= 0 ? -5 : 5);
  const input = { x: targetX, y: 250, z: targetZ, yaw: startingState.stationId ? startingState.yaw : 7, pitch: .6, roll: 1, fuel: 999 };
  const sync = await first.post('multiplayer-api.php?action=sync', input);
  assert.equal(sync.status, 200, await sync.text());
  if (!startingState.stationId) {
    const teleportX = targetX >= 0 ? targetX - 100000 : targetX + 100000;
    const teleport = await first.post('multiplayer-api.php?action=sync', { ...input, x: teleportX });
    assert.equal(teleport.status, 409, 'Sync deve rejeitar salto maior que o deslocamento permitido.');
  }
  const remote = await second.request('multiplayer-api.php?action=players');
  assert.equal(remote.status, 200);
  const ship = (await remote.json()).players.find(item => item.username === pilots[0]);
  assert.ok(ship);
  assert.deepEqual([ship.x, ship.y, ship.z], [targetX, 0, targetZ]);
  assert.ok(Math.abs(ship.yaw - Math.atan2(Math.sin(input.yaw), Math.cos(input.yaw))) < .001);

  const beforeStateResponse = await first.request('multiplayer-api.php?action=state');
  assert.equal(beforeStateResponse.status, 200);
  const beforeState = await beforeStateResponse.json();
  const tamperedSync = await first.post('multiplayer-api.php?action=sync', {
    ...input,
    cargo: { Ferro: 999999, Niquel: 999999, Cobalto: 999999, Gelo: 999999 },
    energy: 1000000,
    weapon: {
      kind: 'singularity', owned: ['pulse', 'ion', 'heavy', 'singularity'],
      installed: true, ammo: 30, upgraded: true,
      mounts: ['pulse', 'ion', 'heavy', 'singularity'].map(kind => ({ kind, ammo: 90 }))
    }
  });
  assert.equal(tamperedSync.status, 200);
  const afterStateResponse = await first.request('multiplayer-api.php?action=state');
  assert.equal(afterStateResponse.status, 200);
  const afterState = await afterStateResponse.json();
  assert.deepEqual(afterState.cargo, beforeState.cargo, 'Sync não deve alterar carga enviada pelo cliente.');
  assert.equal(afterState.energy, beforeState.energy, 'Sync não deve alterar energia enviada pelo cliente.');
  assert.deepEqual(afterState.weapon.owned, beforeState.weapon.owned, 'Sync não deve conceder armas enviadas pelo cliente.');
  assert.equal(afterState.weapon.upgraded, beforeState.weapon.upgraded, 'Sync não deve conceder upgrades enviados pelo cliente.');

  assert.equal((await first.post('multiplayer-api.php?action=sync', { ...input, z: 450001 })).status, 400);

  const positionInput = { ...input, x: 12, z: -18, yaw: 7 };
  assert.equal((await first.post('index.php?action=save-position', positionInput)).status, 200);
  const snapshot = await (await first.request('index.php?action=load-position')).json();
  assert.deepEqual([snapshot.x, snapshot.y, snapshot.z, snapshot.pitch, snapshot.roll], [12, 0, -18, 0, 0]);
  assert.equal((await first.post('index.php?action=save-position', { ...positionInput, pitch: [] })).status, 400);
});
