<?php
declare(strict_types=1);
// Interface theme contract. Client artwork palettes are deliberately not changed.
$root=dirname(__DIR__).'/public/';
$theme=file_get_contents($root.'theme.css');
function verify_theme(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
verify_theme((bool)preg_match('/--studio-accent:\s*#dd9c0e\s*;/i',$theme),'Primary accent');
function luminance(string $hex):float {
 $c=array_map(static function(string $h):float{$v=hexdec($h)/255;return $v<=0.04045?$v/12.92:(($v+0.055)/1.055)**2.4;},str_split($hex,2));
 return $c[0]*0.2126+$c[1]*0.7152+$c[2]*0.0722;
}
function contrast(string $a,string $b):float {$x=luminance($a);$y=luminance($b);return (max($x,$y)+0.05)/(min($x,$y)+0.05);}
foreach(['studio-accent','studio-accent-hover','studio-accent-text','studio-accent-soft','studio-on-accent'] as $name){
 verify_theme((bool)preg_match('/--'.preg_quote($name,'/').':\s*#([a-f0-9]{6})\s*;/i',$theme,$m),'Missing '.$name);$colors[$name]=$m[1];
}
foreach(['studio-accent','studio-accent-hover'] as $fill)verify_theme(contrast($colors[$fill],$colors['studio-on-accent'])>=4.5,'Accessible button text');
foreach(['ffffff','faf8f4',$colors['studio-accent-soft']] as $fill)verify_theme(contrast($fill,$colors['studio-accent-text'])>=4.5,'Accessible link text');
foreach(['style.css','studio.css','identity.css','workspace-shell.css','creative-workspace-v3.css','brand-center.css','calendar.css','campaign-manager.css','login.css','proposals-page.css','platform-nav.css'] as $name){
 $s=file_get_contents($root.$name);
 verify_theme((bool)preg_match('/theme\\.css\\?v=\\d+/',$s),'Shared theme missing: '.$name);
 verify_theme(!preg_match('/--(?:accent|cw-accent|studio-ui-accent|studio-nav-accent|brand-accent|cal-accent|cm-accent):\s*#[a-f0-9]{3,8}\b/i',$s),'Local accent override: '.$name);
}
// The page and the sidebar must use the same live accent token, not a darker
// control color or a hard-coded gold. Keep the WebKit fallback in sync too.
verify_theme((bool)preg_match('/--studio-scroll-thumb:\\s*var\\(--studio-accent\\)\\s*;/',$theme),'Scroll thumb follows primary accent');
verify_theme(str_contains($theme,'scrollbar-color: var(--studio-scroll-thumb) var(--studio-scroll-track)'),'Viewport scrollbar palette');
verify_theme(str_contains($theme,':root::-webkit-scrollbar-thumb { background: var(--studio-scroll-thumb);'),'Viewport WebKit palette');
$shell=file_get_contents($root.'workspace-shell.css');
verify_theme(str_contains($shell,'scrollbar-color: var(--studio-scroll-thumb) var(--studio-scroll-track)'),'Navigation scrollbar palette');
verify_theme(str_contains($shell,'background: var(--studio-scroll-thumb);'),'Navigation WebKit thumb palette');
verify_theme(str_contains($shell,'background: var(--studio-scroll-track);'),'Navigation WebKit track palette');
$nav=file_get_contents($root.'navigation-v2.css');
verify_theme(str_contains($nav,'scrollbar-color:var(--studio-scroll-thumb) var(--studio-scroll-track)'),'Navigation override uses shared palette');
$guard=file_get_contents($root.'ui-contrast.css');
verify_theme(str_contains($guard,'background:#fff3cc!important;color:#302a24!important'),'Light hover pair');
verify_theme(contrast('40372b','ffffff')>=4.5,'Dark navigation hover pair');
verify_theme(contrast('c58a09','211b12')>=4.5,'Gold hover pair');
echo "Central UI theme and WCAG contrast OK\n";
