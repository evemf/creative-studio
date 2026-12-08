"""Prepare private corpus for a future TTS fine-tune; no model training here."""
import argparse, hashlib, json, pathlib, subprocess, tarfile, wave
p=argparse.ArgumentParser();p.add_argument('archive');p.add_argument('output');a=p.parse_args();out=pathlib.Path(a.output);out.mkdir(parents=True,exist_ok=False);(out/'wavs').mkdir();records=[]
with tarfile.open(a.archive) as tar:
    for i,r in enumerate(json.load(tar.extractfile('manifest.json'))):
        member=tar.getmember(r['file']);assert member.isfile() and member.size<=5*1024*1024
        data=tar.extractfile(member).read();assert hashlib.sha256(data).hexdigest()==r['sha256']
        target=out/'wavs'/f'{i:05}.wav'
        subprocess.run(['ffmpeg','-v','error','-i','pipe:0','-ac','1','-ar','24000','-c:a','pcm_s16le',str(target)],input=data,check=True)
        with wave.open(str(target)) as w: duration=w.getnframes()/w.getframerate()
        if not 1<=duration<=25: target.unlink();continue
        records.append({'audio':str(target.relative_to(out)),'text':r['text'],'seconds':duration})
for split,rows in [('train',records[10:]),('validation',records[:5]),('test',records[5:10])]:
    (out/(split+'.jsonl')).write_text(''.join(json.dumps(r,ensure_ascii=False)+'\n' for r in rows),encoding='utf-8')
print(f'{len(records)} clips; {sum(r["seconds"] for r in records)/60:.1f} minutes. Manual review required.')
