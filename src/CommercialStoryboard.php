<?php
declare(strict_types=1);
/** Deterministic storyboard starting points, editable before generation. No fabricated product claims. */
function commercial_storyboard(string $style,string $brief,int $reference):array{
 $plans=[
 'product'=>[
 ['Reveal the actual product in a clean environment; establish shape, materials and silhouette.','dolly_in','medium','normal50','studio'],
 ['Show a distinctive physical detail of the same product; preserve exact visible geometry.','tracking','macro','macro100','studio'],
 ['Show a plausible use or interaction consistent with the brief, without inventing features.','tracking','medium','normal35','soft'],
 ['Finish with a stable hero composition and negative space for editable brand graphics.','locked','close','normal50','studio']],
 'service'=>[
 ['Establish the real context and the audience need described in the brief.','dolly_in','wide','normal35','soft'],
 ['Show a representative process or service interaction, without inventing results.','tracking','medium','normal50','soft'],
 ['Show the service detail or deliverable described, with consistent people and setting.','locked','close','normal50','soft'],
 ['End on a calm composition with space for editable brand message.','locked','medium','normal50','soft']],
 'lifestyle'=>[
 ['Establish the setting and subject with motivated natural motion.','crane','wide','wide24','golden'],
 ['Follow the subject in a plausible interaction consistent with the brief.','tracking','medium','normal35','golden'],
 ['Show a tactile detail with restrained focus and realistic motion.','locked','macro','macro100','soft'],
 ['Close with the same subject and a clean area for the brand message.','dolly_out','medium','normal50','golden']]
 ];
 if(!isset($plans[$style]))throw new InvalidArgumentException('Tipo de anuncio no válido.');
 return array_map(static fn($x)=>['action'=>$x[0],'camera'=>$x[1],'framing'=>$x[2],'lens'=>$x[3],'lighting'=>$x[4],'focus'=>'auto','grade'=>'film','reference'=>$reference],$plans[$style]);
}
