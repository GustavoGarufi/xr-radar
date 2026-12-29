<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ReadmePreview
{
    public function __construct(private CollectorClient $collector) {}

    /**
     * @return array<string, mixed>
     */
    public function forProject(Project $project): array
    {
        $fallback = rtrim((string) $project->html_url, '/').'#readme';
        $cacheKey = 'readme-preview:'.$project->id.':'.$project->external_id;

        return Cache::remember($cacheKey, 3600, function () use ($project, $fallback) {
            try {
                $body = $this->collector->post('/v1/readme', [
                    'run_id' => (string) Str::uuid(),
                    'unit_id' => (string) Str::uuid(),
                    'external_id' => (string) $project->external_id,
                ]);
            } catch (\Throwable) {
                return $this->unavailable($project, $fallback, 'The README preview could not be loaded.');
            }

            $htmlUrl = is_string($body['html_url'] ?? null) && str_starts_with((string) $body['html_url'], 'https://github.com/')
                ? (string) $body['html_url']
                : $fallback;
            $markdown = is_string($body['markdown'] ?? null) ? (string) $body['markdown'] : null;
            if (! ($body['available'] ?? false) || $markdown === null || $markdown === '') {
                return $this->unavailable($project, $htmlUrl, 'GitHub did not return a README for this repository.');
            }

            return [
                'available' => true,
                'full_name' => $project->full_name,
                'path' => $body['path'] ?? 'README.md',
                'html_url' => $htmlUrl,
                'truncated' => (bool) ($body['truncated'] ?? false),
                'html' => $this->render($markdown, $project),
                'note' => ($body['truncated'] ?? false)
                    ? 'The stored preview is truncated. Open the original README on GitHub for the full document.'
                    : 'Preview rendered from GitHub’s official README API. Scripts are not executed.',
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function unavailable(Project $project, string $htmlUrl, string $note): array
    {
        return [
            'available' => false,
            'full_name' => $project->full_name,
            'path' => null,
            'html_url' => $htmlUrl,
            'truncated' => false,
            'html' => null,
            'note' => $note,
        ];
    }

    private function render(string $markdown, Project $project): string
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $html = preg_replace('#<(script|iframe|object|embed|form|link|meta|style)[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<(script|iframe|object|embed|form|link|meta|style)[^>]*/?>#is', '', $html) ?? $html;
        $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $branch = $project->default_branch ?: 'HEAD';
        $blobBase = 'https://github.com/'.$project->full_name.'/blob/'.$branch.'/';
        $rawBase = 'https://raw.githubusercontent.com/'.$project->full_name.'/'.$branch.'/';

        $html = preg_replace_callback('/\s(href|src)="([^"]*)"/i', function (array $match) use ($blobBase, $rawBase) {
            $attr = strtolower($match[1]);
            $url = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5);
            if ($url === '' || str_starts_with($url, '#')) {
                return ' '.$attr.'="'.e($url).'"';
            }
            if (preg_match('#^(https?:)?//#i', $url) || str_starts_with($url, 'mailto:')) {
                if (preg_match('#^https://#i', $url) || str_starts_with($url, 'mailto:')) {
                    return ' '.$attr.'="'.e($url).'"';
                }

                return ' '.$attr.'="#"';
            }
            $path = ltrim($url, '/');
            $safe = $attr === 'src' ? $rawBase.$path : $blobBase.$path;

            return ' '.$attr.'="'.e($safe).'"';
        }, $html) ?? $html;

        $html = preg_replace('/<a\s/i', '<a rel="noreferrer noopener" target="_blank" ', $html) ?? $html;

        return $html;
    }
}
