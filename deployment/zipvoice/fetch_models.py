"""Explicit operator-only download from fixed Hugging Face revisions."""
import pathlib, shutil
from huggingface_hub import hf_hub_download
root=pathlib.Path("/models")
entries=[
 ("ebellob/ZipVoice-CA","e895347631e9fea67e6ca40c5f8ce61484d5b0d1","zipvoice_ca.pt","zipvoice_ca.pt"),
 ("k2-fsa/ZipVoice","6e1814d","zipvoice/model.json","model.json"),
 ("k2-fsa/ZipVoice","6e1814d","zipvoice/tokens.txt","tokens.txt"),
 ("charactr/vocos-mel-24khz","0feb3fd","config.yaml","vocos/config.yaml"),
 ("charactr/vocos-mel-24khz","0feb3fd","pytorch_model.bin","vocos/pytorch_model.bin"),
]
for repo,rev,file,dest in entries:
    path=root/dest
    path.parent.mkdir(parents=True,exist_ok=True)
    source=hf_hub_download(repo_id=repo,revision=rev,filename=file)
    temp=path.with_suffix(path.suffix+".tmp")
    shutil.copyfile(source,temp)
    temp.replace(path)
print("Pinned files present. Real inference still requires a voice sample.")
