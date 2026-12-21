/* Deterministic reel encoder: renders every frame offline and encodes it with WebCodecs (H.264 + Opus in MP4).
 * Unlike MediaRecorder it does not depend on the machine keeping up in real time, so no frame or track is lost.
 * Exposes window.ReelEncoder = { config(width,height,bitrate) -> Promise<config|null>, encode(options) -> Promise<Blob|null> }. */
(() => {
  'use strict';
  const AVC = ['avc1.640028', 'avc1.4d0028', 'avc1.42e028', 'avc1.640032'];
  const SAMPLE_RATE = 48000, CHANNELS = 2, VIDEO_TIMESCALE = 90000;

  async function config(width, height, bitrate) {
    if (!window.isSecureContext || typeof VideoEncoder === 'undefined' || typeof VideoFrame === 'undefined' || typeof AudioEncoder === 'undefined' || typeof AudioData === 'undefined' || typeof OfflineAudioContext === 'undefined') return null;
    let video = null;
    for (const codec of AVC) {
      const c = { codec, width, height, bitrate, framerate: 30, avc: { format: 'avc' } };
      try { if ((await VideoEncoder.isConfigSupported(c)).supported) { video = c; break; } } catch {}
    }
    if (!video) return null;
    const audio = { codec: 'opus', sampleRate: SAMPLE_RATE, numberOfChannels: CHANNELS, bitrate: 128000 };
    try { if (!(await AudioEncoder.isConfigSupported(audio)).supported) return null; } catch { return null; }
    return { video, audio };
  }

  /** options: {config, width, height, duration, fps, canvas, renderFrame(time) (async, draws into canvas), mixAudio(offlineCtx) (sets up sources, may be null), onProgress(ratio), cancelled()} */
  async function encode(o) {
    const fps = o.fps || 30, frames = Math.max(1, Math.ceil(o.duration * fps));
    // Audio: mix offline, then encode to Opus.
    const audioChunks = []; let audioDescription = null;
    if (o.mixAudio) {
      const length = Math.max(1, Math.ceil(o.duration * SAMPLE_RATE));
      const offline = new OfflineAudioContext(CHANNELS, length, SAMPLE_RATE);
      const used = await o.mixAudio(offline);
      if (used) {
        const mixed = await offline.startRendering();
        let audioError = null;
        const enc = new AudioEncoder({ output: (chunk, meta) => { const data = new Uint8Array(chunk.byteLength); chunk.copyTo(data); audioChunks.push({ data, timestamp: chunk.timestamp, duration: chunk.duration }); if (meta?.decoderConfig?.description && !audioDescription) audioDescription = new Uint8Array(meta.decoderConfig.description instanceof ArrayBuffer ? meta.decoderConfig.description : meta.decoderConfig.description.buffer.slice(meta.decoderConfig.description.byteOffset, meta.decoderConfig.description.byteOffset + meta.decoderConfig.description.byteLength)); }, error: e => { audioError = e; } });
        enc.configure(o.config.audio);
        const block = 4800;
        for (let at = 0; at < length; at += block) {
          const n = Math.min(block, length - at), planar = new Float32Array(n * CHANNELS);
          for (let ch = 0; ch < CHANNELS; ch++) planar.set(mixed.getChannelData(Math.min(ch, mixed.numberOfChannels - 1)).subarray(at, at + n), ch * n);
          const data = new AudioData({ format: 'f32-planar', sampleRate: SAMPLE_RATE, numberOfFrames: n, numberOfChannels: CHANNELS, timestamp: Math.round(at / SAMPLE_RATE * 1e6), data: planar });
          enc.encode(data); data.close();
        }
        await enc.flush(); enc.close();
        if (audioError) throw audioError;
      }
    }
    // Video: render each frame offline and encode it.
    const videoChunks = []; let videoDescription = null, videoError = null;
    const venc = new VideoEncoder({ output: (chunk, meta) => { const data = new Uint8Array(chunk.byteLength); chunk.copyTo(data); videoChunks.push({ data, timestamp: chunk.timestamp, key: chunk.type === 'key' }); const d = meta?.decoderConfig?.description; if (d && !videoDescription) videoDescription = new Uint8Array(d instanceof ArrayBuffer ? d : d.buffer.slice(d.byteOffset, d.byteOffset + d.byteLength)); }, error: e => { videoError = e; } });
    venc.configure(o.config.video);
    try {
      for (let i = 0; i < frames; i++) {
        if (o.cancelled()) { venc.close(); return null; }
        if (videoError) throw videoError;
        await o.renderFrame(Math.min(i / fps, Math.max(0, o.duration - 0.001)));
        const frame = new VideoFrame(o.canvas, { timestamp: Math.round(i * 1e6 / fps), duration: Math.round(1e6 / fps) });
        venc.encode(frame, { keyFrame: i % (fps * 2) === 0 }); frame.close();
        while (venc.encodeQueueSize > 6) await new Promise(r => setTimeout(r, 4));
        if (i % 6 === 0) { o.onProgress?.(i / frames); await new Promise(r => setTimeout(r, 0)); }
      }
      await venc.flush();
    } finally { if (venc.state !== 'closed') venc.close(); }
    if (videoError) throw videoError;
    if (!videoChunks.length || !videoDescription) throw new Error('El codificador no ha producido imagen.');
    return mux({ width: o.width, height: o.height, fps, frames, video: videoChunks, videoDescription, audio: audioChunks, audioDescription });
  }

  // ---- Minimal MP4 (ISO BMFF) muxer: one chunk per track, moov before mdat ----
  const enc = new TextEncoder();
  function box(type, ...parts) { const body = concat(parts); const out = new Uint8Array(8 + body.length); new DataView(out.buffer).setUint32(0, out.length); out.set(enc.encode(type), 4); out.set(body, 8); return out; }
  function full(type, version, flags, ...parts) { return box(type, u8(version), u24(flags), ...parts); }
  function concat(parts) { let n = 0; for (const p of parts) n += p.length; const out = new Uint8Array(n); let o = 0; for (const p of parts) { out.set(p, o); o += p.length; } return out; }
  const u8 = v => Uint8Array.of(v & 255);
  const u16 = v => Uint8Array.of((v >> 8) & 255, v & 255);
  const u24 = v => Uint8Array.of((v >> 16) & 255, (v >> 8) & 255, v & 255);
  const u32 = v => { const b = new Uint8Array(4); new DataView(b.buffer).setUint32(0, v >>> 0); return b; };
  const zeros = n => new Uint8Array(n);
  const MATRIX = concat([u32(0x00010000), u32(0), u32(0), u32(0), u32(0x00010000), u32(0), u32(0), u32(0), u32(0x40000000)]);
  function stts(durations) { const runs = []; for (const d of durations) { const last = runs[runs.length - 1]; if (last && last[1] === d) last[0]++; else runs.push([1, d]); } return full('stts', 0, 0, u32(runs.length), ...runs.flatMap(([c, d]) => [u32(c), u32(d)])); }
  function sampleTables(sizes, durations, offset, extra) { return [stts(durations), ...(extra || []), full('stsc', 0, 0, u32(1), u32(1), u32(sizes.length), u32(1)), full('stsz', 0, 0, u32(0), u32(sizes.length), ...sizes.map(u32)), full('stco', 0, 0, u32(1), u32(offset))]; }
  function dinf() { return box('dinf', full('dref', 0, 0, u32(1), full('url ', 0, 1))); }
  function dOps(description) {
    let preSkip = 312, gain = 0;
    if (description && description.length >= 19 && new TextDecoder().decode(description.subarray(0, 8)) === 'OpusHead') { const v = new DataView(description.buffer, description.byteOffset); preSkip = v.getUint16(10, true); gain = v.getInt16(16, true); }
    return box('dOps', u8(0), u8(CHANNELS), u16(preSkip), u32(SAMPLE_RATE), u16(gain & 0xffff), u8(0));
  }
  function mux(m) {
    const vSizes = m.video.map(c => c.data.length), vDur = m.video.map((c, i) => Math.max(1, Math.round(((i + 1 < m.video.length ? m.video[i + 1].timestamp : c.timestamp + 1e6 / m.fps) - c.timestamp) * VIDEO_TIMESCALE / 1e6)));
    const aSizes = m.audio.map(c => c.data.length), aDur = m.audio.map(c => Math.max(1, Math.round((c.duration || 20000) * SAMPLE_RATE / 1e6)));
    const vTotal = vDur.reduce((a, b) => a + b, 0), aTotal = aDur.reduce((a, b) => a + b, 0);
    const movieMs = Math.round(Math.max(vTotal / VIDEO_TIMESCALE, aTotal / SAMPLE_RATE) * 1000);
    const keys = m.video.map((c, i) => c.key ? i + 1 : 0).filter(Boolean);
    const build = (vOffset, aOffset) => {
      const avc1 = box('avc1', zeros(6), u16(1), zeros(16), u16(m.width), u16(m.height), u32(0x00480000), u32(0x00480000), u32(0), u16(1), zeros(32), u16(0x18), u16(0xffff), box('avcC', m.videoDescription));
      const vtrak = box('trak',
        full('tkhd', 0, 3, u32(0), u32(0), u32(1), u32(0), u32(Math.round(vTotal / VIDEO_TIMESCALE * 1000)), zeros(8), u16(0), u16(0), u16(0), u16(0), MATRIX, u32(m.width << 16), u32(m.height << 16)),
        box('mdia', full('mdhd', 0, 0, u32(0), u32(0), u32(VIDEO_TIMESCALE), u32(vTotal), u16(0x55c4), u16(0)), full('hdlr', 0, 0, u32(0), enc.encode('vide'), zeros(12), enc.encode('Video\0')),
          box('minf', full('vmhd', 0, 1, zeros(8)), dinf(), box('stbl', full('stsd', 0, 0, u32(1), avc1), ...sampleTables(vSizes, vDur, vOffset, [full('stss', 0, 0, u32(keys.length), ...keys.map(u32))])))));
      const traks = [vtrak];
      if (m.audio.length) {
        const opus = box('Opus', zeros(6), u16(1), zeros(8), u16(CHANNELS), u16(16), u16(0), u16(0), u32(SAMPLE_RATE << 16 >>> 0), dOps(m.audioDescription));
        traks.push(box('trak',
          full('tkhd', 0, 3, u32(0), u32(0), u32(2), u32(0), u32(Math.round(aTotal / SAMPLE_RATE * 1000)), zeros(8), u16(0), u16(1), u16(0x0100), u16(0), MATRIX, u32(0), u32(0)),
          box('mdia', full('mdhd', 0, 0, u32(0), u32(0), u32(SAMPLE_RATE), u32(aTotal), u16(0x55c4), u16(0)), full('hdlr', 0, 0, u32(0), enc.encode('soun'), zeros(12), enc.encode('Audio\0')),
            box('minf', full('smhd', 0, 0, u16(0), u16(0)), dinf(), box('stbl', full('stsd', 0, 0, u32(1), opus), ...sampleTables(aSizes, aDur, aOffset))))));
      }
      return box('moov', full('mvhd', 0, 0, u32(0), u32(0), u32(1000), u32(movieMs), u32(0x00010000), u16(0x0100), zeros(10), MATRIX, zeros(24), u32(traks.length + 1)), ...traks);
    };
    const ftyp = box('ftyp', enc.encode('isom'), u32(512), enc.encode('isom'), enc.encode('iso2'), enc.encode('avc1'), enc.encode('mp41'));
    const moovSize = build(0, 0).length, dataStart = ftyp.length + moovSize + 8;
    const vBytes = vSizes.reduce((a, b) => a + b, 0), aBytes = aSizes.reduce((a, b) => a + b, 0);
    const moov = build(dataStart, dataStart + vBytes);
    const mdatHeader = concat([u32(8 + vBytes + aBytes), enc.encode('mdat')]);
    return new Blob([ftyp, moov, mdatHeader, ...m.video.map(c => c.data), ...m.audio.map(c => c.data)], { type: 'video/mp4' });
  }

  /** A playable picture, not just container metadata. A timeout is a failed
   * verification, never evidence of a valid export. No autoplay or network. */
  function hasDecodedPicture(blob, timeout=8000) {
    if (!(blob instanceof Blob) || !blob.size) return Promise.resolve(false);
    return new Promise(resolve=>{
      const video=document.createElement('video');const url=URL.createObjectURL(blob);
      let settled=false;let timer;
      const finish=ok=>{if(settled)return;settled=true;clearTimeout(timer);video.onloadedmetadata=video.onloadeddata=video.onerror=null;video.removeAttribute('src');video.load();URL.revokeObjectURL(url);resolve(ok);};
      video.muted=true;video.preload='auto';video.playsInline=true;
      video.onloadedmetadata=()=>{if(!video.videoWidth||!video.videoHeight)finish(false);};
      video.onloadeddata=()=>finish(video.readyState>=2&&video.videoWidth>0&&video.videoHeight>0);
      video.onerror=()=>finish(false);timer=setTimeout(()=>finish(false),timeout);video.src=url;
    });
  }
  window.ReelEncoder = { config, encode, mux, hasDecodedPicture };
})();
