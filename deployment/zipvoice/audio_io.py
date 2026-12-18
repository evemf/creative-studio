"""Bounded conversion of local audio to portable 24 kHz mono PCM WAV."""
import subprocess
import wave

def normalize_pcm(source, dest, max_seconds):
    if not source.is_file() or source.stat().st_size == 0:
        raise ValueError("missing audio")
    subprocess.run(["ffmpeg","-nostdin","-v","error","-y","-protocol_whitelist","file,pipe","-threads","1","-i",str(source),"-map","0:a:0","-vn","-ac","1","-ar","24000","-t",str(max_seconds),"-c:a","pcm_s16le","-f","wav",str(dest)],check=True,timeout=30,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)

def pcm_duration(path, require_signal=False):
    with wave.open(str(path)) as w:
        if w.getnchannels()!=1 or w.getsampwidth()!=2 or w.getframerate()!=24000 or w.getcomptype()!="NONE":
            raise ValueError("invalid PCM format")
        frames=w.getnframes()
        if require_signal:
            remaining=frames
            signal=False
            while remaining:
                n=min(24000,remaining)
                pcm=w.readframes(n)
                if len(pcm)!=n*2:
                    raise ValueError("truncated PCM")
                signal=signal or any(pcm)
                remaining-=n
            if not signal:
                raise ValueError("silent PCM")
        return frames/w.getframerate()
