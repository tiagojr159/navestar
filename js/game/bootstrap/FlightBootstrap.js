import { GameEngine } from '../core/GameEngine.js';
import { GameStateManager } from '../core/GameStateManager.js?v=20261129-state1';
import { EventBus } from '../core/EventBus.js';
import { ResourceManager } from '../core/ResourceManager.js';
import { RemoteShipInterpolation } from '../network/RemoteShipInterpolation.js';
import { FlightQuality } from '../rendering/FlightQuality.js';
import { FlightTutorial } from '../ui/FlightTutorial.js';
import { PlanarCollision } from '../world/PlanarCollision.js';
import { PlanarRoute } from '../world/PlanarRoute.js';

export function createFlightRuntime({
  bodies, player, activeCollision, resize, update, render, updateInterface,
  isDocking, readTutorial, readState, setCelestialRenderer
}) {
  const flightCollisions = new PlanarCollision(bodies, {
    radiusFor: body => body.base || body.ice || body.rare ? 0 : Number(body.r) + 18,
    isActive: activeCollision
  });
  const flightRoute = new PlanarRoute(flightCollisions);
  const remoteShipInterpolation = new RemoteShipInterpolation();
  const flightQuality = new FlightQuality(matchMedia('(pointer: coarse)').matches, resize);
  const diagnostics = createDiagnostics();
  let celestialRenderer = null;
  const tutorial = new FlightTutorial(index => {
    if (index < 0) delete document.body.dataset.tutorialStep;
    else document.body.dataset.tutorialStep = String(index);
  });
  let completedSales = 0;
  let previous, current;
  let started = false;
  const resources = new ResourceManager();
  const events = new EventBus();
  const stateManager = new GameStateManager({ events });
  const synchronizeState = now => {
    const next = readState?.() || 'FLIGHT';
    stateManager.transition(next, { now });
  };
  const copyPose = () => ({ x: player.x, z: player.z, yaw: player.yaw });
  const tutorialState = () => ({ ...readTutorial(), sales: completedSales });
  const engine = new GameEngine({
    update(seconds, now) {
      synchronizeState(now);
      previous = copyPose();
      update(seconds, now);
      current = copyPose();
      synchronizeState(now);
    },
    render(now, alpha) {
      let pose;
      if (previous && current.x === player.x && current.z === player.z && current.yaw === player.yaw) {
        const yawDelta = current.yaw - previous.yaw;
        pose = {
          x: previous.x + (current.x - previous.x) * alpha,
          z: previous.z + (current.z - previous.z) * alpha,
          yaw: previous.yaw + Math.atan2(Math.sin(yawDelta), Math.cos(yawDelta)) * alpha
        };
      }
      render(now, pose);
    },
    updateInterface() {
      updateInterface();
      if (tutorial.step >= 0) tutorial.update(tutorialState());
    },
    isDocking,
    onFrame(elapsed, physicsTime) {
      const sample = flightQuality.record(elapsed, physicsTime);
      if (diagnostics && sample) {
        const runtime = window.NaveDiagnostics?.snapshot() || {};
        const webgl = celestialRenderer?.getRenderStats?.() || {};
        const value = item => item == null ? 'n/d' : String(Math.round(item));
        diagnostics.textContent = [
          sample.fps.toFixed(0) + ' FPS', sample.frameMs.toFixed(1) + ' ms/quadro',
          sample.physicsMs.toFixed(1) + ' ms física', value(runtime.canvasCalls) + ' operações Canvas/quadro',
          value(runtime.entities) + ' corpos visíveis', value(runtime.particles) + ' partículas mineração',
          value(runtime.requestsPerMinute) + ' req/min', runtime.latencyMs == null ? 'latência n/d' : runtime.latencyMs.toFixed(0) + ' ms latência média',
          runtime.snapshotBytes == null ? 'snapshot n/d' : value(runtime.snapshotBytes) + ' B snapshot',
          'último WebGL auxiliar ' + value(webgl.calls) + ' chamadas / ' + value(webgl.triangles) + ' triângulos',
          flightQuality.settings.name
        ].join(' · ');
      }
    }
  });

  events.on('graphics', profile => flightQuality.select(profile));
  events.on('tutorial', () => tutorial.start(tutorialState()));
  events.on('station-sale-completed', () => { completedSales++; });
  events.on('state:change', ({ current }) => { document.body.dataset.flightState = current.toLowerCase(); });
  const legacyEventAdapters = {
    'navestar:graphics': event => events.emit('graphics', event.detail),
    'navestar:tutorial': () => events.emit('tutorial'),
    'navestar:station-sale-completed': () => events.emit('station-sale-completed')
  };
  function start() {
    if (started || resources.disposed) return;
    started = true;
    try { flightQuality.select(localStorage.getItem('navestar-graphics') ?? 'auto'); } catch {}
    resize();
    for (const [name, callback] of Object.entries(legacyEventAdapters)) resources.listen(window, name, callback);
    resources.add(() => events.clear());
    resources.add(() => engine.loop.stop());
    resources.listen(window, 'pagehide', event => {
      if (!event.persisted) resources.dispose();
    });
    synchronizeState(performance.now());
    engine.start();
    import('../rendering/CelestialRenderer.js').then(({ CelestialRenderer }) => {
      celestialRenderer = new CelestialRenderer();
      if (resources.disposed) {
        resources.add(celestialRenderer);
        return;
      }
      resources.add(celestialRenderer);
      setCelestialRenderer(celestialRenderer);
    }).catch(error => console.warn('Renderização 3D indisponível.', error));
  }

  return { flightCollisions, flightRoute, remoteShipInterpolation, flightQuality, stateManager, events, resources, start };
}

function createDiagnostics() {
  if (new URLSearchParams(location.search).get('diagnostics') !== '1') return null;
  const output = document.createElement('output');
  output.className = 'flight-diagnostics';
  output.setAttribute('aria-label', 'Diagnóstico do motor');
  document.body.append(output);
  return output;
}
