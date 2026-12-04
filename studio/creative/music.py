"""Original procedural instrumental bed, no third-party recordings."""
import math, wave, array, subprocess, json, tempfile
from pathlib import Path

def make_bed(path, duration, rate=22050):
    notes=(130.81,164.81,196.0,220.0,146.83,174.61,220.0,196.0)
    with wave.open(str(path),'wb') as w:
        w.setparams((1,2,rate,0,'NONE','not compressed'))
        samples=array.array('h')
        for i in range(int(duration*rate)):
            t=i/rate; beat=t%0.5; f=notes[int(t/0.5)%len(notes)]
            env=min(1,beat/.035)*math.exp(-beat*5)*min(1,t/.5,max(0,(duration-t)/.5))
            samples.append(int(2400*env*(math.sin(2*math.pi*f*t)+.25*math.sin(4*math.pi*f*t))))
        w.writeframes(samples.tobytes())

def add_music(source,output):
    info=json.loads(subprocess.check_output(['ffprobe','-v','error','-show_streams','-show_format','-of','json',str(source)]))
    duration=float(info['format']['duration'])
    with tempfile.TemporaryDirectory() as tmp:
        bed=Path(tmp)/'bed.wav';make_bed(bed,duration)
        cmd=['ffmpeg','-v','error','-y','-i',str(source),'-i',str(bed)]
        if any(s['codec_type']=='audio' for s in info['streams']):
            cmd+=['-filter_complex','[1:a]volume=0.22[m];[0:a][m]amix=inputs=2:duration=first:normalize=0[a]','-map','0:v:0','-map','[a]']
        else: cmd+=['-map','0:v:0','-map','1:a:0']
        subprocess.run(cmd+['-c:v','copy','-c:a','aac','-t',str(duration),'-movflags','+faststart',str(output)],check=True,timeout=180)
