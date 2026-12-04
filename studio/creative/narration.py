"""CPU narration with eSpeak NG and timed, burned-in captions."""
import subprocess, wave, re, os, shutil
from pathlib import Path

def narrate(text, folder):
    folder=Path(folder);folder.mkdir(parents=True,exist_ok=True)
    words=text.split()[:100];chunks=[' '.join(words[i:i+7]) for i in range(0,len(words),7)] or ['Descubre más']
    audio=folder/'voice.wav'; subtitles=folder/'captions.srt'; elapsed=0; entries=[]
    def stamp(t):
        ms=round(t*1000);return f'{ms//3600000:02}:{ms//60000%60:02}:{ms//1000%60:02},{ms%1000:03}'
    with wave.open(str(audio),'wb') as out:
        for i,chunk in enumerate(chunks):
            p=folder/f'part{i}.wav'
            model=os.getenv('PIPER_MODEL','')
            if model:
                subprocess.run(['piper','--model',model,'--output_file',str(p)],input=chunk,text=True,check=True,timeout=60)
            else:
                subprocess.run([shutil.which('espeak-ng') or 'espeak','-v','es','-s','155','-w',str(p),'--',chunk],check=True,timeout=30)
            with wave.open(str(p),'rb') as src:
                if i==0:out.setparams(src.getparams())
                duration=src.getnframes()/src.getframerate();out.writeframes(src.readframes(src.getnframes()))
            entries.append(f'{i+1}\n{stamp(elapsed)} --> {stamp(elapsed+duration)}\n{chunk}\n');elapsed+=duration;p.unlink()
    subtitles.write_text('\n'.join(entries),encoding='utf-8');return audio,subtitles,elapsed
