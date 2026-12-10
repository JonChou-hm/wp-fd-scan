<?php

/** Checks saved listings against one provider candidate without exposing protected values. */
class LSD_Business_Data_Matches
{
    public function find(array $place): array
    {
        $statuses = array_merge(LSD_Business_Data::LISTING_STATUSES, [LSD_Base::STATUS_DENIED]);
        $existing = LSD_Business_Data::existing_listing($place['id'], 0, array_merge($statuses, ['trash']));
        if ($existing) return ['type' => 'exact'] + self::listing_reference($existing);

        $name = $this->text($place['name']);
        $fields = [
            'address' => [$this->text($place['address'])],
            'phone' => array_map([$this, 'phone'], $place['metadata']['phones']),
            'website' => array_map([$this, 'website'], $place['metadata']['websites']),
        ];
        if ($name === '' || !array_filter(array_merge(...array_values($fields)), 'strlen')) return ['type' => 'none'];

        // A single word is a broad prefilter. WordPress phrase search can miss
        // short names whose punctuation became spaces during normalization.
        $word = array_reduce(explode(' ', $name), static fn(string $longest, string $next): string => strlen($next) > strlen($longest) ? $next : $longest, '');
        $posts = get_posts([
            'post_type' => LSD_Base::PTYPE_LISTING,
            'post_status' => $statuses,
            's' => $word,
            'sentence' => true,
            'search_columns' => ['post_title'],
            'posts_per_page' => -1,
        ]);

        foreach ($posts as $post)
        {
            if ($this->text($post->post_title) !== $name) continue;

            $saved = [
                'address' => $this->text((string) get_post_meta($post->ID, 'lsd_address', true)),
                'phone' => $this->phone((string) get_post_meta($post->ID, 'lsd_phone', true)),
                'website' => $this->website((string) get_post_meta($post->ID, 'lsd_website', true)),
            ];
            $agreed = ['name'];
            foreach ($saved as $field => $value)
                if ($value !== '' && in_array($value, $fields[$field], true)) $agreed[] = $field;

            if (count($agreed) > 1)
            {
                $reference = self::listing_reference((int) $post->ID);
                return ['type' => 'possible'] + ($reference ? ['fields' => $agreed] + $reference : []);
            }
        }

        return ['type' => 'none'];
    }

    public static function listing_reference(int $id): array
    {
        if (!$id || get_post_type($id) !== LSD_Base::PTYPE_LISTING || !current_user_can('edit_post', $id)) return [];

        return ['listing_id' => $id, 'edit_url' => (string) get_edit_post_link($id, 'raw')];
    }

    private function text(string $value): string
    {
        $value = remove_accents(LSD_Business_Data::decode_business_title($value));

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($value)));
    }

    private function phone(string $value): string
    {
        return (string) preg_replace('/\D/', '', $value);
    }

    private function website(string $value): string
    {
        $host = strtolower((string) wp_parse_url($value, PHP_URL_HOST));
        if ($host === '') return '';

        return preg_replace('/^www\./', '', $host) . rtrim((string) wp_parse_url($value, PHP_URL_PATH), '/');
    }
}
