/**
 * 音频管理器 (Web Audio API 合成版)
 * 使用 OscillatorNode 合成音效，不依赖外部音频文件
 */

class AudioManager {
    constructor() {
        this.soundEnabled = true;
        this.musicEnabled = true;
        this.soundVolume = 0.7;
        this.musicVolume = 0.5;
        this.ctx = null;
        this._initPromise = null;
        this._comboLevel = 0;

        // 加载设置
        try {
            const settings = LocalStorageManager.getSettings();
            this.soundEnabled = settings.soundEnabled !== false;
            this.musicEnabled = settings.musicEnabled !== false;
            this.soundVolume = settings.soundVolume || 0.7;
            this.musicVolume = settings.musicVolume || 0.5;
        } catch(e) {}
    }

    _ensureCtx() {
        if (!this.ctx) {
            this.ctx = new (window.AudioContext || window.webkitAudioContext)();
        }
        if (this.ctx.state === 'suspended') {
            this.ctx.resume();
        }
        return this.ctx;
    }

    // ===== 首次用户交互时自动 resume =====
    static _globalInit() {
        const resume = () => {
            if (audioManager && audioManager.ctx && audioManager.ctx.state === 'suspended') {
                audioManager.ctx.resume();
            }
        };
        ['click','touchstart','keydown'].forEach(evt => {
            document.addEventListener(evt, resume, { once: true });
        });
    }

    // ===== Web Audio 音效合成 =====

    _playTone(freq, duration, type = 'sine', rampEnd = null, rampStart = 0) {
        const ctx = this._ensureCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = type;
        osc.frequency.setValueAtTime(freq, ctx.currentTime + rampStart);
        if (rampEnd !== null) {
            osc.frequency.linearRampToValueAtTime(rampEnd, ctx.currentTime + rampStart + duration);
        }
        gain.gain.setValueAtTime(this.soundVolume * 0.3, ctx.currentTime + rampStart);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + rampStart + duration);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(ctx.currentTime + rampStart);
        osc.stop(ctx.currentTime + rampStart + duration);
    }

    _playNoise(duration, filterFreq = 1000) {
        const ctx = this._ensureCtx();
        const bufferSize = ctx.sampleRate * duration;
        const buffer = ctx.createBuffer(1, bufferSize, ctx.sampleRate);
        const data = buffer.getChannelData(0);
        for (let i = 0; i < bufferSize; i++) {
            data[i] = Math.random() * 2 - 1;
        }
        const source = ctx.createBufferSource();
        source.buffer = buffer;
        const filter = ctx.createBiquadFilter();
        filter.type = 'bandpass';
        filter.frequency.value = filterFreq;
        filter.Q.value = 0.5;
        const gain = ctx.createGain();
        gain.gain.setValueAtTime(this.soundVolume * 0.2, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + duration);
        source.connect(filter);
        filter.connect(gain);
        gain.connect(ctx.destination);
        source.start();
        source.stop(ctx.currentTime + duration);
    }

    _playDescending(notes, noteDuration, type = 'sine') {
        const ctx = this._ensureCtx();
        notes.forEach((freq, i) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = type;
            osc.frequency.setValueAtTime(freq, ctx.currentTime + i * noteDuration);
            gain.gain.setValueAtTime(this.soundVolume * 0.25, ctx.currentTime + i * noteDuration);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + (i + 1) * noteDuration);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(ctx.currentTime + i * noteDuration);
            osc.stop(ctx.currentTime + (i + 1) * noteDuration);
        });
    }

    // ===== 音效方法 =====

    _soundClick() {
        this._playTone(800, 0.05, 'sine');
    }

    _soundSuccess() {
        this._playDescending([523, 659, 784], 0.08);  // C5-E5-G5
    }

    _soundFail() {
        this._playTone(400, 0.2, 'sawtooth', 100);
    }

    _soundCollect() {
        const ctx = this._ensureCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(1200, ctx.currentTime);
        gain.gain.setValueAtTime(this.soundVolume * 0.3, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.06);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.06);

        const osc2 = ctx.createOscillator();
        const gain2 = ctx.createGain();
        osc2.type = 'sine';
        osc2.frequency.setValueAtTime(1600, ctx.currentTime + 0.06);
        gain2.gain.setValueAtTime(this.soundVolume * 0.3, ctx.currentTime + 0.06);
        gain2.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.15);
        osc2.connect(gain2);
        gain2.connect(ctx.destination);
        osc2.start(ctx.currentTime + 0.06);
        osc2.stop(ctx.currentTime + 0.15);
    }

    _soundExplosion() {
        this._playNoise(0.2, 800);
        const ctx = this._ensureCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(150, ctx.currentTime);
        osc.frequency.exponentialRampToValueAtTime(30, ctx.currentTime + 0.25);
        gain.gain.setValueAtTime(this.soundVolume * 0.4, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.25);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.25);
    }

    _soundMove() {
        this._playTone(300, 0.04, 'square');
    }

    _soundCollision() {
        this._playTone(150, 0.1, 'triangle');
    }

    _soundRotate() {
        this._playTone(600, 0.05, 'sine');
    }

    _soundDrop() {
        this._playTone(200, 0.15, 'sine', 50);
    }

    _soundCombo() {
        this._comboLevel++;
        const baseFreq = 523 + (this._comboLevel - 1) * 80; // C5 up per level
        this._playDescending([baseFreq, baseFreq * 1.25, baseFreq * 1.5], 0.06);
    }

    _soundGameOver() {
        this._playDescending([392, 330, 262], 0.15, 'triangle'); // G4-E4-C4
    }

    // ===== 公共 API（与旧版兼容）=====

    /**
     * 播放音效
     * @param {string} soundName - 音效名称
     */
    playSound(soundName) {
        if (!this.soundEnabled) return;
        const map = {
            click: '_soundClick',
            success: '_soundSuccess',
            fail: '_soundFail',
            collect: '_soundCollect',
            explosion: '_soundExplosion',
            move: '_soundMove',
            collision: '_soundCollision',
            rotate: '_soundRotate',
            drop: '_soundDrop',
            combo: '_soundCombo',
            gameOver: '_soundGameOver'
        };
        const method = map[soundName];
        if (method && this[method]) {
            try { this[method](); } catch(e) { console.debug('音效播放失败:', e); }
        }
    }

    /**
     * 播放背景音乐（当前为占位，合成版不生成持续BGM）
     */
    playMusic(trackName) {
        if (!this.musicEnabled) return;
        // BGM 合成较复杂，当前保留接口不报错
    }

    /**
     * 停止背景音乐
     */
    stopMusic() {
        // 无持续性 BGM，无需操作
    }

    setSoundVolume(volume) {
        this.soundVolume = Math.max(0, Math.min(1, volume));
        this.saveSettings();
    }

    setMusicVolume(volume) {
        this.musicVolume = Math.max(0, Math.min(1, volume));
        this.saveSettings();
    }

    toggleSound() {
        this.soundEnabled = !this.soundEnabled;
        this.saveSettings();
        return this.soundEnabled;
    }

    toggleMusic() {
        this.musicEnabled = !this.musicEnabled;
        if (!this.musicEnabled) this.stopMusic();
        this.saveSettings();
        return this.musicEnabled;
    }

    isSoundEnabled() { return this.soundEnabled; }
    isMusicEnabled() { return this.musicEnabled; }

    resetCombo() { this._comboLevel = 0; }

    saveSettings() {
        try {
            const settings = LocalStorageManager.getSettings();
            settings.soundEnabled = this.soundEnabled;
            settings.musicEnabled = this.musicEnabled;
            settings.soundVolume = this.soundVolume;
            settings.musicVolume = this.musicVolume;
            LocalStorageManager.saveSettings(settings);
        } catch(e) {}
    }
}

// 全局实例
let audioManager;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        audioManager = new AudioManager();
        AudioManager._globalInit();
    });
} else {
    audioManager = new AudioManager();
    AudioManager._globalInit();
}
