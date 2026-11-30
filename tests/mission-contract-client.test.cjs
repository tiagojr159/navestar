const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

test('multiplayer missions restore and advance only through server contract actions', () => {
  const missions = fs.readFileSync(path.join(__dirname, '../js/missions.js'), 'utf8');
  const page = fs.readFileSync(path.join(__dirname, '../index.php'), 'utf8');

  assert.match(missions, /options\.startMission\(draft\)/);
  assert.match(missions, /options\.pickupMission\(activeMission\)/);
  assert.match(missions, /result\.mission\) Object\.assign\(mission, result\.mission\)/);
  assert.match(missions, /options\.loadMission\(mission\)/);
  assert.match(missions, /await options\.cancelMission\(activeMission\)/);
  for (const action of ['mission-start', 'mission-pickup', 'mission-payout', 'mission-cancel', 'mission-state']) {
    assert.ok(page.includes(`'${action}'`), `missing client call for ${action}`);
  }
});
