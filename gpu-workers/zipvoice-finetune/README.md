# Ajust fi de la veu personal (ZipVoice-CA)

Worker serverless de RunPod que ajusta realment els pesos de ZipVoice-CA (Apache-2.0)
amb el corpus de la titular, seguint `egs/zipvoice/run_finetune.sh` del commit fixat.

Estat: **preparat però mai executat**. No s’ha construït la imatge ni creat cap endpoint.
Cal verificar en la primera construcció els arguments de `prepare_tokens` i del mòdul
d’entrenament (el Dockerfile comprova que els mòduls existeixen al recipe fixat, no els
noms dels paràmetres). Una versió només passa a «preparada» si els pesos reals arriben
per `voice-finetune-io.php` i superen les comprovacions de format, mida i hash.

Requisits abans d’executar-lo (tots decisions de la titular):
1. Corpus vàlid: com a mínim 10 minuts d’entrenament (30 recomanats) i bona cobertura fonètica.
2. Consentiment explícit per enviar el corpus al proveïdor de GPU (es registra).
3. Endpoint RunPod amb capacitat `voice_finetune`, GPU de 24 GB, 0 workers actius, màxim 1.
4. Tarifa verificada `runpod / gpu:<endpoint> / voice_finetune` i autorització de despesa aprovada.

Flux: el corpus s’empaqueta al servidor (TSV `{id}\t{text}\t{wav}` sense capçalera,
divisió determinista entrenament / validació / prova), el worker el baixa amb un enllaç
signat que caduca, entrena, fa la mitjana de checkpoints i puja els pesos amb un PUT signat.
El directori de treball s’esborra en acabar. Els pesos es desen a `private-voices/models`
i el servei privat els carrega des de `/personal` (només lectura).
