<?php
declare(strict_types=1);
require_once __DIR__.'/ArtDirection.php';
/** Shared vocabulary for a shot, not a physical camera-control guarantee. */
function cinematic_camera_options():array {
 return [
 'locked'=>['Cámara fija','locked-off camera, stable frame'],
 'tracking'=>['Seguimiento','motivated tracking shot following the subject'],
 'dolly_in'=>['Acercamiento físico','slow physical dolly-in with natural parallax'],
 'dolly_out'=>['Alejamiento físico','slow physical dolly-out revealing the environment'],
 'pan'=>['Panorámica','controlled lateral pan with a stable horizon'],
 'orbit'=>['Órbita','gentle partial orbit with consistent perspective'],
 'tilt'=>['Inclinación','controlled vertical tilt revealing the subject'],
 'crane'=>['Elevación','smooth rising camera revealing the spatial relationships'],
 'handheld'=>['Cámara al hombro','restrained stabilized handheld tracking, no repetitive jitter']
 ];
}
function cinematic_framing_options():array {
 return ['auto'=>['Automático','preserve the intended framing'],'wide'=>['Plano general','wide establishing composition'],'medium'=>['Plano medio','medium shot, readable subject'],'close'=>['Primer plano','close-up with deliberate focal point'],'macro'=>['Detalle','macro detail with coherent focus']];
}
function cinematic_motion_prompt(string $action,string $camera='locked',string $framing='auto'):string {
 $action=trim($action);$c=cinematic_camera_options();$f=cinematic_framing_options();
 if(!preg_match('//u',$action)||mb_strlen($action)<3||mb_strlen($action)>1000||!isset($c[$camera],$f[$framing]))throw new InvalidArgumentException('Describe la acción y selecciona una dirección de cámara válida.');
 return $action.'. Camera: '.$c[$camera][1].'. Framing: '.$f[$framing][1].'. Independent visible subject action from the opening frame, physically plausible secondary motion, coherent identity, geometry and lighting. Preserve the reference subject. Hold a coherent composition, preserve screen direction and motivated eyelines, realistic shutter-like motion blur, controlled highlights, consistent color temperature and depth of field. One continuous take with observable subject motion, natural contact and inertia, no repeated oscillation or artificial camera shake. No static photograph, camera-only zoom, slideshow, flicker, added lettering or logos. '.visual_realism_motion_rules();
}

/** Bounded model-suggested shot direction; invalid enum values do not become engine settings. */
function cinematic_shot_direction(array $shot,string $fallback):array {
 $action=is_string($shot['action']??null)?trim($shot['action']):'';if(mb_strlen($action)<3||!preg_match('//u',$action))$action=trim($fallback);if(!preg_match('//u',$action)||mb_strlen($action)<3)$action='Natural visible subject action in the scene';
 $camera=$shot['camera']??'locked';$framing=$shot['framing']??'auto';
 return ['action'=>mb_substr($action,0,1000),'camera'=>is_string($camera)&&isset(cinematic_camera_options()[$camera])?$camera:'locked','framing'=>is_string($framing)&&isset(cinematic_framing_options()[$framing])?$framing:'auto'];
}
