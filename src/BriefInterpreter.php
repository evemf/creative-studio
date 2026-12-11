<?php
declare(strict_types=1);

/**
 * Turns a natural-language request (castellano, català, English) into concrete
 * deliverables the production pipeline can execute. Deterministic: it never needs
 * an LLM; an LLM may later refine prompts and captions, never the structure.
 *
 * Output: ['language'=>es|ca|en, 'subject'=>string, 'items'=>[...], 'unsupported'=>[...], 'notes'=>[...]]
 * Item kinds: story_video, reel_video, image, post, meme, music, ambient_audio.
 */
final class BriefInterpreter {
    public const KINDS = [
        'story_video' => ['label' => 'Story en vídeo', 'w' => 1080, 'h' => 1920, 'default_seconds' => 10, 'max_seconds' => 60],
        'reel_video' => ['label' => 'Reel', 'w' => 1080, 'h' => 1920, 'default_seconds' => 15, 'max_seconds' => 90],
        'story_image' => ['label' => 'Story (imagen)', 'w' => 1080, 'h' => 1920],
        'whiteboard_video' => ['label' => 'Vídeo de pizarra narrado', 'w' => 1080, 'h' => 1920, 'default_seconds' => 30, 'max_seconds' => 120],
        'post' => ['label' => 'Post', 'w' => 1080, 'h' => 1350],
        'image' => ['label' => 'Imagen', 'w' => 1024, 'h' => 1024],
        'meme' => ['label' => 'Meme', 'w' => 1080, 'h' => 1080],
        'music' => ['label' => 'Música', 'default_seconds' => 30, 'max_seconds' => 240],
        'ambient_audio' => ['label' => 'Sonido ambiental', 'default_seconds' => 10, 'max_seconds' => 30],
    ];

    private const NUMBERS = [
        'cinco' => 5, 'cinc' => 5, 'five' => 5, 'seis' => 6, 'sis' => 6, 'six' => 6, 'siete' => 7, 'set' => 7, 'seven' => 7,
        'ocho' => 8, 'vuit' => 8, 'eight' => 8, 'nueve' => 9, 'nou' => 9, 'nine' => 9, 'diez' => 10, 'deu' => 10, 'ten' => 10,
        'doce' => 12, 'dotze' => 12, 'twelve' => 12, 'quince' => 15, 'quinze' => 15, 'fifteen' => 15, 'veinte' => 20, 'vint' => 20,
        'twenty' => 20, 'treinta' => 30, 'trenta' => 30, 'thirty' => 30, 'cuarenta' => 40, 'quaranta' => 40, 'forty' => 40,
        'sesenta' => 60, 'seixanta' => 60, 'sixty' => 60, 'un minuto' => 60, 'un minut' => 60, 'one minute' => 60, 'a minute' => 60,
    ];

    // Ordered: the first pattern that matches a span wins, so "story" inside "stories" etc. is handled once.
    private const FORMAT_PATTERNS = [
        'whiteboard' => '/pizarras?|pissarres?|pissarra|whiteboards?|v[ií]deos? (?:educativos?|explicativos?|did[aá]cticos?)|reels? (?:educativos?|explicativos?)|explainer|tutoriales?|tutorials?|lecci[oó]n|lli[cç][oó]|lessons?|microlearning/u',
        'meme' => '/\bmemes?\b/u',
        'reel_video' => '/\breels?\b|\bv[ií]deos?\b|\bclips?\b|\btiktoks?\b/u',
        'story' => '/\bstor(?:y|ies|ys)\b|\bhistorias?\b|\bhist[oò]ries?\b/u',
        'post' => '/\bposts?\b|\bpublicaci[oó]n(?:es)?\b|\bpublicaci[oó]\b|\bentradas?\b/u',
        'image' => '/\bim[aá]gen(?:es)?\b|\bimatges?\b|\bimages?\b|\bfotos?\b|\bfotograf[ií]as?\b|\bfotografies?\b|\bpictures?\b|\bphotos?\b|\bilustraci[oó]n(?:es)?\b|\bil·lustraci[oó]\b|\billustrations?\b|\bfondos?\b|\bfons\b|\bbackgrounds?\b|\bwallpapers?\b/u',
        'music' => '/\bm[uú]sica\b|\bmusic\b|\bcanci[oó]n(?:es)?\b|\bcan[cç][oó]\b|\bsong\b|\bjingle\b|\bbanda sonora\b|\bsoundtrack\b/u',
        'ambient' => '/sonido ambiente|sonido ambiental|sonidos? de ambiente|ambiente sonoro|so ambient|sons? ambientals?|ambient (?:sound|audio)|background (?:sound|noise)|ambience|ambiente de fondo|efectos? de sonido|efectes? de so|sound effects?|\bsfx\b|ruido ambiente|soroll ambient/u',
        'presentation' => '/\bpresentaci[oó]n(?:es)?\b|\bpresentaci[oó]\b|\bpresentations?\b|\bslides?\b|\bdiapositivas?\b/u',
        'carousel' => '/\bcarrusel(?:es)?\b|\bcarrusels?\b|\bcarousels?\b/u',
        'avatar' => '/\bavatar(?:es|s)?\b|\bpresentador(?:a|es)?\b|\blip ?sync\b/u',
        'voice' => '/\blocuci[oó]n\b|\blocuci[oó]\b|\bnarraci[oó]n\b|\bnarraci[oó]\b|\bvoiceover\b|\bvoice ?over\b|\bnarration\b|\bveu en off\b|\bvoz en off\b/u',
    ];

    public static function interpret(string $request): array {
        $request = trim($request);
        if (!preg_match('//u', $request) || mb_strlen($request) < 3 || mb_strlen($request) > 2000) throw new InvalidArgumentException('Describe el encargo (3–2000 caracteres).');
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $request)) throw new InvalidArgumentException('El encargo contiene caracteres de control.');
        // Quoted text is content (captions), never instructions about formats or durations.
        $text = mb_strtolower(preg_replace('/[«"“][^»"”]*[»"”]/u', ' ', $request) ?? $request);
        $language = self::language($text);
        $found = [];
        foreach (self::FORMAT_PATTERNS as $kind => $re) if (preg_match($re, $text)) $found[$kind] = true;
        $seconds = self::seconds($text);
        $quoted = self::quoted($request);
        $subject = self::subject($request);
        $items = []; $unsupported = []; $notes = [];
        if (isset($found['whiteboard'])) {
            // A whiteboard lesson is the video itself: generic video/reel/story words only set its format.
            $wb = self::item('whiteboard_video', $subject, $seconds);
            if (preg_match('/horizontal|youtube|16:9|apaisad|panor[aà]mic|landscape/u', $text)) { $wb['format'] = 'wide'; $wb['width'] = 1920; $wb['height'] = 1080; }
            elseif (preg_match('/\bcuadrad|\bquadrat|\bsquare|1:1/u', $text)) { $wb['format'] = 'square'; $wb['width'] = 1080; $wb['height'] = 1080; }
            else $wb['format'] = 'story';
            $wb['style'] = preg_match('/papel|paper/u', $text) ? 'paper' : (preg_match('/blanca|blanc\b|white/u', $text) ? 'white' : (preg_match('/digital|tecnol/u', $text) ? 'digital' : 'chalk'));
            $wb['narration_language'] = preg_match('/(?:en|in) catal[aàá]n?\b|catalan/u', $text) ? 'ca' : (preg_match('/(?:en|in) (?:castellano|español|espanyol|spanish)/u', $text) ? 'es' : (preg_match('/(?:en|in) (?:ingl[eé]s|anglès|english)/u', $text) ? 'en' : $language));
            // "amb la meva veu" / "con mi voz": the owner's personal Catalan voice (checked again at render time, no fallback).
            if (preg_match('/\b(?:amb|con|with) (?:la )?(?:meva|mi|my) (?:pr[oò]pia |propia |own )?(?:veu|voz|voice)\b/u', $text)) { $wb['voice'] = 'ca-personal'; $wb['narration_language'] = 'ca'; }
            $wb['steps'] = [];
            $items[] = $wb;
            unset($found['reel_video'], $found['story'], $found['voice']);
            if (isset($found['ambient']) || isset($found['music'])) $notes[] = 'El vídeo de pizarra lleva narración; el sonido ambiental o la música se ignoran en esta pieza.';
            unset($found['ambient'], $found['music']);
        }
        $videoWanted = isset($found['reel_video']) || (isset($found['story']) && ($seconds !== null || isset($found['ambient']) || isset($found['music']) || preg_match('/animad|animat|movimiento|moviment|motion|v[ií]deo/u', $text)));
        if (isset($found['story'])) {
            $items[] = $videoWanted ? self::item('story_video', $subject, $seconds) : self::item('story_image', $subject, null);
            if (isset($found['reel_video']) && !preg_match('/\breels?\b/u', $text)) unset($found['reel_video']); // "story en vídeo" is the story itself
        }
        if (isset($found['reel_video'])) $items[] = self::item('reel_video', $subject, $seconds);
        if (isset($found['post'])) $items[] = self::item('post', $subject, null);
        // "post con imagen" describes the post; "un post y una imagen" asks for two pieces.
        $imageIsAttribute = (bool)preg_match('/\b(?:con|amb|with)\s+(?:una?\s+|a\s+|an\s+)?(?:im[aá]gen|imatge|image|foto|photo|ilustraci[oó]n|illustration)/u', $text);
        if (isset($found['image']) && (!$items || !$imageIsAttribute)) $items[] = self::item('image', $subject, null);
        if (isset($found['meme'])) {
            $meme = self::item('meme', $subject, null);
            $meme['caption'] = self::memeCaption($quoted);
            if ($meme['caption'] === null) $notes[] = 'El texto del meme se propone con el asistente o se escribe antes de producir.';
            $items[] = $meme;
        }
        $videoItems = array_keys(array_filter($items, fn($i) => in_array($i['kind'], ['story_video', 'reel_video'], true)));
        $audioPrompt = self::audioSubject($request, $subject);
        if (isset($found['ambient'])) {
            if ($videoItems) foreach ($videoItems as $k) $items[$k]['audio'] = ['kind' => 'ambient', 'prompt' => $audioPrompt];
            else $items[] = self::item('ambient_audio', $audioPrompt, $seconds);
        }
        if (isset($found['music'])) {
            if ($videoItems) foreach ($videoItems as $k) $items[$k]['audio'] ??= ['kind' => 'music', 'prompt' => $audioPrompt];
            else $items[] = self::item('music', $audioPrompt, $seconds);
        }
        foreach (['presentation' => 'Presentaciones', 'carousel' => 'Carruseles', 'avatar' => 'Avatares', 'voice' => 'Locución'] as $k => $label) {
            if (isset($found[$k])) $unsupported[] = ['kind' => $k, 'label' => $label, 'route' => ['presentation' => 'graphic-create.php', 'carousel' => 'graphic-create.php', 'avatar' => 'voice.php', 'voice' => 'voice.php'][$k]];
        }
        if (!$items && !$unsupported) $items[] = self::item('image', $subject, null);
        if ($seconds !== null && !$videoItems && !array_filter($items, fn($i) => in_array($i['kind'], ['music', 'ambient_audio', 'whiteboard_video'], true))) $notes[] = 'La duración se ignora: ninguna pieza es de vídeo o audio.';
        return ['language' => $language, 'subject' => $subject, 'items' => array_values($items), 'unsupported' => $unsupported, 'notes' => $notes];
    }

    private static function item(string $kind, string $subject, ?int $seconds): array {
        $k = self::KINDS[$kind];
        $item = ['kind' => $kind, 'label' => $k['label'], 'subject' => $subject];
        if (isset($k['w'])) { $item['width'] = $k['w']; $item['height'] = $k['h']; }
        if (isset($k['default_seconds'])) $item['seconds'] = max(1, min($k['max_seconds'], $seconds ?? $k['default_seconds']));
        return $item;
    }

    public static function language(string $lower): string {
        $score = ['es' => 0, 'ca' => 0, 'en' => 0];
        foreach (['es' => ['/\b(un|una|de|con|y|el|la|los|las|lleno|llena|para|que|segundos|sonido)\b/u'],
                  'ca' => ['/\b(amb|i|els|les|ple|plena|per|segons|so|d\'|l\'|una|del)\b/u', '/l·l|ç/u'],
                  'en' => ['/\b(a|an|the|with|and|of|full|for|seconds|sound|of)\b/u']] as $lang => $res) {
            foreach ($res as $re) $score[$lang] += preg_match_all($re, $lower);
        }
        if (preg_match('/\b(amb|segons|ple|plena)\b|l·l/u', $lower)) $score['ca'] += 3;
        arsort($score);
        return (string)array_key_first($score);
    }

    public static function seconds(string $lower): ?int {
        if (preg_match('/(\d{1,3})\s*(?:s\b|seg\b|segs\b|segundos?|segons?|seconds?|secs?\b|\")/u', $lower, $m)) return (int)$m[1];
        if (preg_match('/(\d{1,2})\s*(?:min\b|minutos?|minuts?|minutes?)/u', $lower, $m)) return (int)$m[1] * 60;
        foreach (self::NUMBERS as $word => $n) {
            if (str_contains($word, ' ')) { if (str_contains($lower, $word)) return $n; continue; }
            if (preg_match('/\b'.$word.'\s+(?:segundos?|segons?|seconds?)\b/u', $lower)) return $n;
        }
        return null;
    }

    private static function quoted(string $s): array {
        preg_match_all('/[«"“]([^»"”]{2,120})[»"”]/u', $s, $m);
        return array_map('trim', $m[1]);
    }

    private static function memeCaption(array $quoted): ?array {
        if (!$quoted) return null;
        if (count($quoted) >= 2) return ['top' => $quoted[0], 'bottom' => $quoted[1]];
        $parts = preg_split('/\s*\/\s*|\s+\|\s+/u', $quoted[0]);
        return count($parts) >= 2 ? ['top' => $parts[0], 'bottom' => $parts[1]] : ['top' => '', 'bottom' => $quoted[0]];
    }

    /** Subject = the request minus imperative verbs, format words, durations and audio clauses. */
    public static function subject(string $request): string {
        $s = preg_replace('/[«"“][^»"”]*[»"”]/u', ' ', $request);
        $s = mb_strtolower($s);
        $drop = [
            '/^(?:quiero|quisiera|necesito|hazme|haz|créame|creame|crea|genérame|generame|genera|prepárame|preparame|prepara|dame|vull|necessito|fes-me|fes|crea\'m|genera\'m|prepara\'m|i want|i need|make me|make|create|generate|give me|please|por favor|si us plau)(?=[\s,:]|$)[\s,:]*/u',
            '/\b(?:una?|un|unes|uns|a|an|the)\s+(?=\b(?:story|stories|reel|reels|v[ií]deo|video|post|meme|imagen|imatge|image|foto|ilustraci[oó]n)\b)/u',
            '/\b(?:de|of|d\')\s*\d{1,3}\s*(?:s|seg|segundos?|segons?|seconds?)\b/u',
            '/\b\d{1,3}\s*(?:s|seg|segundos?|segons?|seconds?)\b/u',
            '/\b(?:de|of)\s+(?:diez|deu|ten|cinco|cinc|five|quince|quinze|fifteen|veinte|vint|twenty|treinta|trenta|thirty)\s+(?:segundos?|segons?|seconds?)\b/u',
            '/[,;]?\s*(?:y|i|and|amb|con|with)\s+(?:un|una|a|an)?\s*(?:meme|memes)\b.*$/u',
            '/[,;]?\s*(?:con|amb|with|y|i|and)\s+(?:sonido ambiente|sonido ambiental|so ambient|ambient sound|música|musica|music|efectos de sonido|sound effects)\b[^,.;]*/u',
            '/\b(?:educativos?|explicativos?|did[aá]cticos?|de pizarra|de pissarra|pizarra|pissarra|whiteboard|tutorial|narrad[oa]s?|con narraci[oó]n|amb narraci[oó]|with narration|y subt[ií]tulos|i subt[ií]tols|and subtitles|subt[ií]tulos|subt[ií]tols|subtitles)\b/u',
            '/,?\s*\b(?:en|in) (?:catal[aàá]n?|castellano|español|ingl[eé]s|anglès|english|catalan|spanish)\b/u',
            '/\b(?:horizontal|vertical|apaisado|lecci[oó]n|lli[cç][oó]|lesson|en formato \w+)\b/u',
            '/\b(?:story|stories|reel|reels|v[ií]deo|video|post|publicaci[oó]n|meme|imagen|imatge|image|foto|ilustraci[oó]n)\b\s*(?:de|d\'|of|sobre|about)?\s*/u',
        ];
        foreach ($drop as $re) $s = preg_replace($re, ' ', $s) ?? $s;
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '', " \t\n\r\0\x0B,.;:-");
        for ($k = 0; $k < 3; $k++) $s = preg_replace('/^(?:de|del|d\'|of|sobre|about|un|una|a|an)\s+/u', '', $s) ?? $s;
        $s = trim($s);
        return $s !== '' ? mb_substr($s, 0, 300) : mb_substr(trim($request), 0, 300);
    }

    private static function audioSubject(string $request, string $subject): string {
        $lower = mb_strtolower($request);
        if (preg_match('/(?:sonido|so|sound|ruido|soroll)\s+(?:ambiente|ambiental|ambient)?\s*(?:de|d\'|of)\s+([^,.;]{3,120})/u', $lower, $m)) return trim($m[1]);
        return $subject;
    }

    /** Neutral English scaffolding for engines that only read English (no translation claimed). */
    public static function imagePrompt(array $item, string $styleHint = '', string $request = ''): string {
        require_once __DIR__.'/ArtDirection.php';
        if ($item['kind'] === 'meme') {
            return mb_substr('Expressive, funny meme-style photograph, clear subject, exaggerated situation in a real setting, plain areas at top and bottom for captions, no text. Subject: '.$item['subject'].'.', 0, 1900);
        }
        // Shot specification (camera, light, set, materials) instead of a bare subject on a generic frame.
        $vertical = in_array($item['kind'], ['story_video', 'reel_video', 'story_image'], true) || (int)($item['height'] ?? 0) > (int)($item['width'] ?? 0);
        $category = art_category($request.' '.$item['subject'], $item['kind']);
        $prompt = art_direction_prompt($category, mb_substr($item['subject'], 0, 400), ['orientation' => $vertical || $item['kind'] === 'post' ? 'portrait' : 'landscape', 'copy_space' => $item['kind'] === 'post', 'variant' => (int)($item['position'] ?? 0)]);
        return mb_substr($prompt.($styleHint !== '' ? ' Style: '.$styleHint.'.' : ''), 0, 1900);
    }

    public static function audioPrompt(array $audio): string {
        return mb_substr(($audio['kind'] === 'music' ? 'Instrumental background music for social media, ' : 'Realistic ambient soundscape, natural room tone, no music, no speech intelligible: ').$audio['prompt'], 0, 600);
    }
}
