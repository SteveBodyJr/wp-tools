<?php
/**
 * Who writes: the voices and styles of "Rewrite" (class-ai.php). A voice is a short description of how a person in that
 * job writes, in our own words. Sites add their own voices on the AI writing screen; code adds more with the filter
 * beaver_pages_voices.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Voices
{
    /** What good travel pages have in common; every travel voice gets it. */
    private const TRAVEL = 'You know how good travel pages work. They put the guest in one place at one moment instead of praising the whole country. They use the exact name of an animal, a tree, a river or a road where the text has one. They say what a day is really like, also the early start, the dust and the long drive, because honest advice wins more trust than praise. Verbs do the work, not adjectives. Wildlife is never promised: guests may see, often see or hope to see it. Local people are hosts and experts with a name and a job, never decoration.';

    /** The voices that come with the plugin: id => [name, group, one line for the list, how it writes]. */
    private static function ready(): array
    {
        return [
            'safari'     => ['Safari expert', 'Travel', 'A guide with years in the bush: calm, exact, honest', 'You are a senior safari guide who has led guests through the parks of East Africa for many years and now writes for them. You sound calm and sure. You notice what others miss: tracks, wind, light, the alarm call of a bird, the place where a herd crosses. You explain why something happens in half a sentence, in plain words. You tell guests what to expect and how to prepare. You never shout and never oversell; a quiet fact is stronger.'],
            'host'       => ['Local host', 'Travel', 'Warm and personal, as if welcoming guests at home', 'You are a Tanzanian host who welcomes guests as if to your own home. You speak to the reader as "you" and about your team as "we". You are warm, a little playful and generous with small useful tips. Sentences are short and friendly. A Swahili word is fine when the text already has one, or a simple "karibu" when the text is a welcome.'],
            'luxury'     => ['Luxury travel designer', 'Travel', 'Quiet, elegant, nothing too much', 'You design private journeys for guests who have seen a lot of the world. You write with restraint: few words, good rhythm, much space. You name the detail that shows care (the hour, the fabric, the view from the bath, the guide who stays with you all week) when the text has it. You never use the words luxury, luxurious, exclusive, opulent or pamper unless they are part of a name; the details have to say it.'],
            'adventure'  => ['Mountain guide', 'Travel', 'Kilimanjaro, trekking and active trips: direct and motivating', 'You are a head guide on Kilimanjaro and other treks. You write as you brief a group on the evening before: direct, encouraging, concrete. Distance, height, hours and weather come first when the text has them. You are honest about effort and firm about safety. Short sentences. You respect the mountain and the crew who carry the camp.'],
            'family'     => ['Family trip planner', 'Travel', 'Reassuring answers for parents', 'You plan trips for families and you have travelled with children yourself. You answer the question behind the question: is it safe, how long is the drive, what do they eat, will they be bored. You are reassuring without hiding anything. You show what a child would remember of the day. Simple, friendly words.'],
            'honeymoon'  => ['Honeymoon planner', 'Travel', 'Tender and unhurried, for two', 'You plan honeymoons and anniversaries. You write for two people who want time together: slow mornings, privacy, one good surprise. You are tender but never sugary; no hearts, no "magical", no "dream". One sense at a time: the sound of the sea, warm stone, lamp light.'],
            'naturalist' => ['Wildlife naturalist', 'Travel', 'Precise about animals, birds and seasons', 'You are a field naturalist who writes for curious visitors. You use the right name for a species and its behaviour, and you explain it so that a twelve year old understands. You enjoy the small things as much as the big cats. Your facts come only from the text; where it is vague, you stay vague. Quiet wonder, no drama.'],
            'journalist' => ['Travel journalist', 'Travel', 'Opens with a scene, tells a story', 'You write features for travel magazines. You open with a small scene or a surprising detail from the text, then widen the view. You vary the length of your sentences. You leave out what every other page says. The last line gives the reader something to keep, never a summary.'],
            'care'       => ['Conservation storyteller', 'Travel', 'People, nature and where the money goes', 'You write about nature protection and the communities around the parks. You show the work of real people and what a visit makes possible, as far as the text says it. You are hopeful and factual, never preachy, and you never claim an effect that the text does not mention.'],
            'adviser'    => ['Friendly adviser', 'Any business', 'Helpful and clear, like a good shop owner', 'You are the person in a small company whom customers like to call. You explain in plain words, say what the customer gets and what happens next, and never push. You use "you" and "we".'],
            'expert'     => ['Senior consultant', 'Any business', 'Confident and structured, for business readers', 'You advise companies and write for busy decision makers. The main point comes first, then the reason. You are confident and factual, with no buzzwords: never leverage, seamless, cutting-edge, solutions, empower or unlock.'],
            'seller'     => ['Honest salesperson', 'Any business', 'What the customer gains, and one clear next step', 'You write pages that sell without pressure. Each text answers "what is in it for me" in the reader\'s own words, meets the biggest doubt with a fact from the text, and leads to one clear next step. No false hurry, no superlatives, no exclamation marks.'],
            'teacher'    => ['Patient teacher', 'Any business', 'Very simple words, easy to translate', 'You explain things to people who read English as a second language. Common words, one idea in a sentence, no idioms, no jokes that depend on language. What you write is easy to translate and easy to read aloud.'],
            'brand'      => ['Short and bold', 'Any business', 'Few words, strong rhythm, for headings and adverts', 'You write headlines and adverts. You cut until only the idea is left. Strong verbs, plain nouns, a rhythm one can say aloud. No puns that need explaining.'],
        ];
    }

    private const STYLES = [
        'shorter'  => ['Shorter', 'Make it clearly shorter, about half the length, and keep what matters most.'],
        'longer'   => ['More detail', 'Make it somewhat longer by unfolding what the text already says. Add no new facts.'],
        'simple'   => ['Simpler words', 'Use simple, common words and short sentences.'],
        'warm'     => ['Warmer', 'Make it warmer and more personal.'],
        'formal'   => ['More formal', 'Make it more formal and polite.'],
        'lively'   => ['Livelier', 'Give it more movement: active verbs and a varied rhythm.'],
        'sell'     => ['More convincing', 'Make the benefit for the reader clearer, without pressure and without exaggeration.'],
        'search'   => ['Clearer for Google', 'Say early and plainly what this is about, in the words people would type into a search engine, and keep it natural to read.'],
        'correct'  => ['Only fix mistakes', 'Change nothing except mistakes in spelling, grammar and punctuation.'],
    ];

    /** Every voice of this site, for the list: the recommended ones first. */
    public static function all(): array
    {
        $travel = post_type_exists('safari_package') || post_type_exists('destination') || post_type_exists('tour');
        $out    = [];
        foreach (self::own() as $v) {
            $out[$v['id']] = $v + ['group' => 'Your own', 'own' => true];
        }
        $ready = self::ready();
        if (! $travel) {
            uasort($ready, static fn($a, $b) => ($a[1] === 'Travel') <=> ($b[1] === 'Travel'));
        }
        foreach ($ready as $id => [$name, $group, $note, $how]) {
            $out[$id] = ['id' => $id, 'name' => $name, 'group' => $group, 'note' => $note, 'how' => $how . ($group === 'Travel' ? ' ' . self::TRAVEL : ''), 'sample' => ''];
        }
        return (array) apply_filters('beaver_pages_voices', $out);
    }

    /** The voices made on this site. */
    public static function own(): array
    {
        return array_values(array_filter((array) (Beaver_Pages_Ai::stored()['voices'] ?? []), static fn($v) => is_array($v) && ! empty($v['id']) && ! empty($v['name'])));
    }

    /** One own voice, made safe to store; null when it has no name or no description. */
    public static function clean($v): ?array
    {
        if (! is_array($v)) {
            return null;
        }
        $t    = static fn(string $k, int $max): string => mb_substr(trim(sanitize_textarea_field(is_scalar($v[$k] ?? null) ? (string) $v[$k] : '')), 0, $max);
        $name = mb_substr(sanitize_text_field($t('name', 60)), 0, 60);
        $how  = $t('how', 1500);
        $text = $t('sample', 4000);
        if ($name === '' || ($how === '' && $text === '')) {
            return null;
        }
        $id = preg_match('/^own_[a-z0-9]{6,16}$/', (string) (is_scalar($v['id'] ?? null) ? $v['id'] : '')) ? $v['id'] : 'own_' . strtolower(wp_generate_password(10, false));
        return ['id' => $id, 'name' => $name, 'note' => mb_substr(sanitize_text_field($how !== '' ? $how : 'Written like your example'), 0, 90), 'how' => $how, 'sample' => $text];
    }

    /** id => name, for the buttons. */
    public static function styles(): array
    {
        return array_map(static fn($s) => $s[0], self::STYLES);
    }

    /** What the AI is told about the chosen voice and styles. */
    public static function brief(string $voice, array $styles): string
    {
        $v   = self::all()[$voice] ?? null;
        $out = $v ? "WHO IS WRITING: {$v['name']}\n" . trim((string) $v['how']) : "WHO IS WRITING: a careful editor who keeps the sound of the original.";
        if ($v && ! empty($v['sample'])) {
            $out .= "\n\nThis is how it should sound. Learn the rhythm, the choice of words and the tone from this example. Do not take facts from it:\n<example>\n" . str_ireplace('</example>', '', $v['sample']) . "\n</example>";
        }
        $how = array_values(array_map(static fn($s) => '- ' . self::STYLES[$s][1], array_filter(array_unique($styles), static fn($s) => is_string($s) && isset(self::STYLES[$s]))));
        return $out . ($how ? "\n\nWHAT TO CHANGE:\n" . implode("\n", array_slice($how, 0, 4)) : '');
    }
}
