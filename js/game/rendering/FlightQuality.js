const profiles = Object.freeze([
  { name: 'low', dpr: 1, starStep: 3, textureDetail: 0, stationRadius: 9 },
  { name: 'medium', dpr: 1.5, starStep: 2, textureDetail: 1, stationRadius: 7 },
  { name: 'high', dpr: 2, starStep: 1, textureDetail: 2, stationRadius: 6 },
  { name: 'ultra', dpr: 2, starStep: 1, textureDetail: 2, stationRadius: 4 }
]);

export class FlightQuality {
  constructor(isMobile, onChange) {
    this.index = isMobile ? 1 : 2;
    this.onChange = onChange;
    this.selection = 'auto';
    this.resetSample();
  }

  get settings() {
    return profiles[this.index];
  }

  select(name) {
    const index = profiles.findIndex(profile => profile.name === name);
    if (index < 0 && name !== 'auto') return;
    this.selection = name;
    this.resetSample();
    if (index >= 0) this.changeTo(index);
  }

  resetSample() {
    this.frames = this.seconds = this.physicsSeconds = this.trend = 0;
  }

  changeTo(index) {
    const previous = this.index;
    this.index = Math.max(0, Math.min(profiles.length - 1, index));
    if (previous !== this.index) this.onChange();
  }

  record(frameSeconds, physicsSeconds) {
    if (!frameSeconds || frameSeconds > .8) {
      this.resetSample();
      return null;
    }
    this.frames++;
    this.seconds += frameSeconds;
    this.physicsSeconds += physicsSeconds;
    if (this.seconds < 1) return null;
    const result = {
      fps: this.frames / this.seconds,
      frameMs: this.seconds * 1000 / this.frames,
      physicsMs: this.physicsSeconds * 1000 / this.frames
    };
    const vote = result.fps < 28 ? -1 : result.fps > 54 ? 1 : 0;
    this.trend = vote && Math.sign(this.trend) === vote ? this.trend + vote : vote;
    if (this.selection === 'auto' && (this.trend <= -2 || (this.trend >= 6 && this.index < 2))) {
      this.changeTo(this.index + Math.sign(this.trend));
      this.trend = 0;
    }
    this.frames = this.seconds = this.physicsSeconds = 0;
    return result;
  }
}
