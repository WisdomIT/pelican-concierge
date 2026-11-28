<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 번역 키가 문구 자리에 들어간 시작점(preset)을 고친다.
 *
 * 패널 1.0.0-rc 에 v1.7.1 이하를 **새로 설치**하면 026·027 의 시드가 `trans()` 로 문구를
 * 가져오려다 키 문자열(`concierge::strings.preset_label_status`)을 그대로 저장했다 — 설치 시점에
 * 플러그인의 번역 네임스페이스가 아직 등록되지 않아서다. 채팅 사이드바의 버튼에 그 키가 보인다.
 *
 * ⚠ 값이 **정확히 그 키인 칸만** 바꾼다. 운영자가 고쳐 쓴 문구, 직접 만든 시작점, 그리고
 *   beta 패널에서 제대로 심긴 설치는 건드리지 않는다 — 그런 곳에서는 아무 일도 하지 않는다.
 */
return new class extends Migration
{
    private const PREFIX = 'concierge::strings.';

    public function up(): void
    {
        if (!Schema::hasTable('concierge_presets')) {
            return;
        }

        $lines = [];

        foreach (['en', 'ko'] as $locale) {
            $lines[$locale] = (array) require dirname(__DIR__, 2) . "/lang/{$locale}/strings.php";
        }

        $resolve = function (mixed $value, string $locale) use ($lines): mixed {
            if (!is_string($value) || !str_starts_with($value, self::PREFIX)) {
                return $value;
            }

            $key = substr($value, strlen(self::PREFIX));

            return $lines[$locale][$key] ?? $lines['en'][$key] ?? $value;
        };

        $rows = DB::table('concierge_presets')
            ->where('label', 'like', self::PREFIX . '%')
            ->orWhere('prompt', 'like', self::PREFIX . '%')
            ->get();

        foreach ($rows as $row) {
            $update = [
                'label' => $resolve($row->label, 'en'),
                'prompt' => $resolve($row->prompt, 'en'),
            ];

            foreach (['label_translations', 'prompt_translations'] as $column) {
                $translations = json_decode((string) $row->{$column}, true);

                if (!is_array($translations)) {
                    continue;
                }

                foreach ($translations as $locale => $text) {
                    $translations[$locale] = $resolve($text, (string) $locale);
                }

                $update[$column] = json_encode($translations, JSON_UNESCAPED_UNICODE);
            }

            DB::table('concierge_presets')->where('id', $row->id)->update($update);
        }
    }

    public function down(): void
    {
        // 되돌릴 것이 없다 — 키 문자열로 돌려놓는 것은 고장을 복원하는 일이다.
    }
};
