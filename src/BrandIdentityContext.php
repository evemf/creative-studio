<?php
declare(strict_types=1);
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/BrandSemantics.php';
require_once __DIR__.'/EditorialInterests.php';
require_once __DIR__.'/CreativeFeedback.php';

function brand_identity_context(array $brand,array $profile,array $kit):array {
 return [
  'name'=>(string)$brand['name'],'description'=>mb_substr((string)($brand['context']??''),0,3000),
  'palette'=>$kit['colors'],'heading_font'=>$kit['heading_font'],'body_font'=>$kit['body_font'],'handle'=>$kit['handle'],
  'social_profiles'=>array_values(array_filter($profile['accounts']??[],static fn($a)=>in_array($a['platform']??'', ['instagram','facebook','tiktok','linkedin'],true))),
  'slogans'=>$profile['slogans']??[],'editorial_interests'=>$profile['editorial_interests']??[],
  'preferred_hashtags'=>editorial_hashtags_normalize($profile['editorial_hashtags']??[]),'editorial_exclusions'=>$profile['editorial_exclusions']??[],
  'creative_dna'=>$profile['creative_dna']??[],'scene_logo_allowed'=>!empty($profile['brand_scene_logo']),
  'has_logo'=>!empty($kit['logo']),'logo_resource'=>$kit['logo'],'logo_variants'=>$profile['logos']??[],
  'content_language'=>$profile['content_language']??null,'semantic'=>brand_semantic_editor_context(brand_semantic($profile)),
  'signature'=>brand_editorial_signature($brand,$profile,$kit)
 ];
}
