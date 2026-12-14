<?php
declare(strict_types=1);
/**
 * Art direction for open image models (FLUX.2 klein, SDXL). Turns a short subject into a shot specification:
 * category, camera and lens, light, set and surfaces, composition, palette and finish. FLUX models ignore negative
 * prompts, so unwanted results (flat colour backdrops, text, plastic skin) are excluded with positive wording.
 */

const ART_CATEGORIES = ['photo', 'product', 'illustration', 'mockup', 'campaign', 'character'];

/** Detect what kind of picture a request asks for (Spanish, Catalan or English). */
function art_category(string $text, string $kind = 'post'): string {
    $t = mb_strtolower($text);
    if (preg_match('/mockup|packaging|envase|envàs|embalaje|caja de|camiseta|samarreta|t-shirt|taza|tassa|\bmug\b|tote|merch|etiqueta|botella|ampolla/u', $t)) return 'mockup';
    if (preg_match('/ilustraci|il·lustraci|illustration|dibujo|dibuix|acuarela|aquarel|vector|flat design|cómic|còmic|comic/u', $t)) return 'illustration';
    if (preg_match('/personaje|personatge|character|mascota|avatar/u', $t)) return 'character';
    if (preg_match('/producto|producte|product|bodeg[oó]n|still life|catálogo|catàleg/u', $t)) return 'product';
    if (preg_match('/campaña|campanya|campaign|key visual|branding|lanzamiento|llançament/u', $t)) return 'campaign';
    return 'photo';
}

/** Deterministic variation so a batch is not ten copies of the same set-up. */
function art_pick(array $options, string $seed): string {
    return $options[crc32($seed) % count($options)];
}

function art_direction_prompt(string $category, string $subject, array $opt = []): string {
    if (!in_array($category, ART_CATEGORIES, true)) throw new InvalidArgumentException('Categoría artística no válida');
    $subject = trim(preg_replace('/\s+/u', ' ', $subject));
    if ($subject === '' || mb_strlen($subject) > 400) throw new InvalidArgumentException('Describe el tema (1–400 caracteres)');
    $seed = $category.'|'.$subject.'|'.($opt['variant'] ?? 0);
    $vertical = ($opt['orientation'] ?? 'portrait') !== 'landscape';
    $space = !empty($opt['copy_space']) ? ' Leave calm, uncluttered space in the upper third for a headline.' : '';
    $palette = trim((string)($opt['palette'] ?? ''));
    $palette = $palette !== '' ? ' Colour palette: '.$palette.'.' : '';
    $spec = match ($category) {
        'photo' => [
            'Editorial photograph of '.$subject.', photographed on location in a real, lived-in setting with depth: foreground detail, subject in the mid-ground and a softly blurred background.',
            art_pick(['35mm lens at f/2', '50mm lens at f/1.8', '85mm lens at f/2.2', '28mm lens at f/4, environmental framing'], $seed.'l'),
            art_pick(['soft window light from the side with gentle falloff', 'golden-hour sun with warm rim light', 'overcast daylight, even and natural', 'practical lamps and warm ambient light in the evening'], $seed.'i'),
            'Natural skin and material textures, true-to-life colour, subtle film grain, documentary authenticity.',
        ],
        'product' => [
            'Premium commercial product photograph of '.$subject.', styled on a tactile surface such as honed stone, oiled oak or linen, with a few complementary props that tell where it is used.',
            art_pick(['100mm macro lens, shallow depth of field', '85mm lens, three-quarter hero angle', 'top-down flat lay, 50mm lens'], $seed.'l'),
            art_pick(['large softbox key light with a crisp specular highlight and a gentle shadow', 'hard directional sunlight with sculpted shadows', 'diffused daylight with a reflector fill'], $seed.'i'),
            'Accurate materials, crisp edges, realistic reflections and contact shadows, catalogue-grade retouching. Any label or packaging is completely blank and unbranded: plain paper or a single simple shape, so the real brand artwork can be applied afterwards.',
        ],
        'illustration' => [
            'Professional editorial illustration of '.$subject.', a clear story told through a strong focal character or object inside a detailed environment.',
            art_pick(['textured gouache with visible brush strokes', 'risograph-style print with two or three spot colours and grain', 'contemporary digital painting with painterly light', 'clean vector shapes with subtle paper texture and hand-drawn line accents'], $seed.'s'),
            'Considered composition with overlapping planes, a sense of scale and depth, intentional limited palette, light and shadow that model the forms.',
            'Finished, gallery-quality artwork by a skilled illustrator.',
        ],
        'mockup' => [
            'Realistic product mockup of '.$subject.', shown as a real manufactured object in use, with correct proportions, printing on the material and believable wear.',
            art_pick(['styled on a studio table with natural props', 'in a real shop or café environment', 'held in hands in a natural lifestyle scene', 'flat lay with complementary objects'], $seed.'s'),
            art_pick(['soft daylight from a large window', 'warm interior light with gentle shadows', 'diffused studio light with a soft gradient'], $seed.'i'),
            'Accurate fabric, paper, ceramic or glass texture, natural folds and reflections, packaging and merchandise photography. The printed design is purely pictorial with no lettering at all; leave plain areas where the real logo will be placed afterwards.',
        ],
        'campaign' => [
            'Advertising campaign key visual about '.$subject.', a single bold idea with a clear hero subject and a surprising but believable situation.',
            art_pick(['wide 24mm lens with dramatic perspective', '50mm lens, eye-level, cinematic', 'low angle 35mm lens, heroic framing'], $seed.'l'),
            art_pick(['cinematic contrast with a coloured accent light', 'clean high-key daylight', 'moody low-key light with a strong rim'], $seed.'i'),
            'High production value, art-directed set, considered styling, magazine-cover finish.',
        ],
        'character' => [
            'Character design of '.$subject.', full figure with a distinctive silhouette, readable expression and consistent costume details that can be reproduced across scenes.',
            art_pick(['three-quarter view in a natural pose', 'front view, relaxed stance', 'dynamic action pose'], $seed.'p'),
            'Soft key light with a clear rim, simple but real environment for context.',
            'Polished, consistent proportions and colours, professional animation pre-production quality.',
        ],
    };
    $frame = $vertical ? ' Vertical framing.' : ' Horizontal framing.';
    return mb_substr(implode(' ', $spec).$palette.$space.$frame
        .' The scene has a real environment and texture rather than an empty single-colour backdrop. No text, letters, logos or watermarks anywhere in the image.', 0, 1900);
}

/** Instruction for a language model that writes prompts: the same shot-spec discipline. */
function art_direction_llm_rules(): string {
    return 'Write each image_prompt as a shot specification in English, 60–120 words: subject and action; real setting with foreground, mid-ground and background; '
        .'camera and lens; light (direction, quality, time of day); materials and textures; colour palette; composition. Never ask for an empty or single-colour background '
        .'unless the request does. Never include text, letters, logos or watermarks. For products use commercial photography; for illustrations name a concrete technique; '
        .'for merchandise or packaging describe a realistic mockup of the physical object in use. Choose a deliberate visual hierarchy and composition that survives mobile crops. For moving shots specify shot scale, motivated camera movement, consistent screen direction and lighting, and one action per shot. Reserve text-safe space; avoid generic stock-photo clichés, implausible anatomy, and gratuitous effects. '.visual_realism_editorial_rules();
}

/** Art-directed advertising scene, with an empty physical surface for exact artwork placement later. */
const BRAND_SCENE_SURFACES=[
 'street'=>'A person walking naturally through a city street with a takeaway coffee, passing a clearly visible bus shelter advertising panel. Keep the rectangular poster surface blank, front-facing and unobstructed.',
 'coffee'=>'Natural café lifestyle photography, a person holding a takeaway paper coffee cup, the cup has a clearly visible blank printable panel on the front.',
 'packaging'=>'Commercial product photography in a realistic setting, with an unprinted packaging face, accurately rendered material and believable contact shadows.',
 'retail'=>'A shop exterior in a lively street, with a large flat empty sign above the entrance, viewed nearly front-on, realistic glass and reflections.',
 'screen'=>'A lifestyle scene with a smartphone or display, the flat screen facing the camera, empty and free from reflections that obscure the artwork.',
 'event'=>'A real event or conference environment with a blank rectangular banner or display surface, positioned naturally in the scene.'
];
function brand_scene_prompt(string $scene,string $subject,array $colors):string {
 if(!isset(BRAND_SCENE_SURFACES[$scene]))throw new InvalidArgumentException('Escenario no válido');
 $subject=trim($subject);if($subject===''||mb_strlen($subject)>400)throw new InvalidArgumentException('Describe la escena (1–400 caracteres).');
 $palette=implode(', ',array_filter(array_slice($colors,0,5),fn($c)=>is_string($c)&&preg_match('/^#[a-f0-9]{6}$/iD',$c)));
 return mb_substr(BRAND_SCENE_SURFACES[$scene].' Creative brief: '.$subject.'. Realistic editorial advertising photography, coherent visual storytelling, natural human proportions, rich environment, natural light and realistic shadows. '.($palette?'Brand accents in '.$palette.'. ':'').'Keep the reserved artwork surface completely blank, no invented text, logos or watermarks. Preserve sufficient space for later composition.',0,1800);
}

function visual_realism_image_rules():string {
 return 'When photographic, use authentic material texture, imperfect real-world detail, believable lens perspective, physically consistent light, contact shadows and reflections; preserve exact product shape and proportions from references. When illustrative, choose a deliberate coherent technique. Avoid plastic skin, floating props, impossible anatomy and decorative clutter.';
}
function visual_realism_motion_rules():string {
 return 'Give the action a clear start, progression and end, with believable acceleration, weight, gravity, contact, independent secondary movement and consistent subject identity. Camera movement must reveal information rather than substitute for subject action. Preserve exposure, light direction, object geometry and screen direction; avoid repeated gestures, warped hands and frozen faces.';
}
function visual_realism_editorial_rules():string {
 return visual_realism_image_rules().' '.visual_realism_motion_rules().' Vary content between useful demonstrations, factual cultural or scientific discoveries, visual humor, original storytelling, product-in-use advertising, graphic explanation and narrative scenes as appropriate to the brand. Do not equate professional quality with one style. For multi-shot productions use establishing, medium, close and detail shots where motivated; do not request multiple cuts within a single continuous-shot engine. Respect platform safe areas, add brand artwork later from real assets, and label synthetic historical reconstructions.';
}
