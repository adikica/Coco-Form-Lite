<?php
// includes/AiClient.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * One question to one of five AI services, one small JSON answer. No policy here: what is asked, when, and what an
 * answer or an error leads to is AiCheck's work.
 *
 * The services say «no credit» in many ways, some of them undocumented (Anthropic: a 400 with a sentence). So an error
 * is sorted by what it means for the next message, not by its exact code:
 *
 *   refused  will not go away by itself, and has nothing to do with this message: key, credit, spend limit
 *   rejected the service did not take this request: a wrong model, or something in this one message
 *   busy     goes away by itself: rate limit, overload, timeout, network
 *   unusable an answer came, but not one we can read. A visitor's text can cause it, so it says nothing about the account
 */
final class AiClient
{
    private const MAX_BYTES = 65536;

    /** Order = order in Settings. */
    public const PROVIDERS = [
        'anthropic' => ['name' => 'Claude (Anthropic)', 'model' => 'claude-haiku-5-5',      'keys' => 'https://platform.claude.com/settings/keys'],
        'openai'    => ['name' => 'ChatGPT (OpenAI)',   'model' => 'gpt-6-luna',            'keys' => 'https://platform.openai.com/api-keys'],
        'google'    => ['name' => 'Gemini (Google)',    'model' => 'gemini-3.5-flash-lite', 'keys' => 'https://aistudio.google.com/api-keys'],
        'mistral'   => ['name' => 'Mistral',            'model' => 'mistral-small-2603',    'keys' => 'https://console.mistral.ai/api-keys'],
        'deepseek'  => ['name' => 'DeepSeek',           'model' => 'deepseek-flash',        'keys' => 'https://platform.deepseek.com/api_keys'],
    ];

    /**
     * @param array<string,mixed> $schema JSON Schema of the answer: an object, every property required.
     * @return array{ok:bool,data:array<string,mixed>,error:string,status:int,message:string,ms:int}
     *         error: '' or refused | rejected | busy | unusable; message: the service's own words, without the key
     */
    public static function ask(string $provider, string $key, string $model, string $system, string $user, array $schema, int $timeout = 5): array
    {
        $start = microtime(true);
        if (!isset(self::PROVIDERS[$provider]) || $key === '') {
            return self::result('refused', 0, 'No service or no key.', $start);
        }

        if (self::other_service($provider, $key)) {
            return self::result('refused', 0, '', $start); // never hand one company the key of another
        }

        [$url, $headers, $body] = self::request($provider, $key, $model !== '' ? $model : self::PROVIDERS[$provider]['model'], $system, $user, $schema);
        $json = wp_json_encode($body);
        if ($json === false) {
            return self::result('unusable', 0, 'The message could not be encoded.', $start);
        }

        $response = wp_remote_post($url, [
            'timeout'             => $timeout, // of the whole answer, also one that trickles in
            'redirection'         => 0,        // the key goes to this address and nowhere else
            'limit_response_size' => self::MAX_BYTES,
            'headers'             => $headers + ['Content-Type' => 'application/json'],
            'body'                => $json,
        ]);
        if (is_wp_error($response)) {
            return self::result('busy', 0, self::clean($response->get_error_message(), $key), $start);
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $answer = json_decode((string) wp_remote_retrieve_body($response), true);
        $answer = is_array($answer) ? $answer : [];
        if ($status !== 200) {
            $limit = wp_remote_retrieve_header($response, 'x-ratelimit-limit-req-minute');
            return self::result(self::sort_error($provider, $status, $answer, is_string($limit) ? $limit : ''), $status, self::clean(self::error_text($answer), $key), $start);
        }

        $text = self::answer_text($provider, $answer);
        $data = $text !== '' ? json_decode($text, true) : null;
        if (!is_array($data) || array_is_list($data) || array_diff(array_keys((array) ($schema['properties'] ?? [])), array_keys($data)) !== []) {
            return self::result('unusable', 200, 'The answer was not in the expected form.', $start);
        }

        return ['data' => $data] + self::result('', 200, '', $start);
    }

    /** Whether the key says by its first letters that it is for another service. Most mistakes are a key pasted for the wrong one. */
    private static function other_service(string $provider, string $key): bool
    {
        foreach (['anthropic' => '/^sk-ant-/', 'openai' => '/^sk-(?:proj|svcacct|admin)-/', 'google' => '/^AIza/'] as $service => $start) {
            if ($service !== $provider && preg_match($start, $key)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{ok:bool,data:array<string,mixed>,error:string,status:int,message:string,ms:int} */
    private static function result(string $error, int $status, string $message, float $start): array
    {
        return ['ok' => $error === '', 'data' => [], 'error' => $error, 'status' => $status, 'message' => $message, 'ms' => (int) round((microtime(true) - $start) * 1000)];
    }

    /**
     * Thinking is off or at its lowest everywhere: it would eat the small token limit and the seconds a visitor waits.
     *
     * @param array<string,mixed> $schema
     * @return array{0:string,1:array<string,string>,2:array<string,mixed>} address, headers, body
     */
    private static function request(string $provider, string $key, string $model, string $system, string $user, array $schema): array
    {
        $bearer = ['Authorization' => 'Bearer ' . $key];

        return match ($provider) {
            'anthropic' => ['https://api.anthropic.com/v1/messages', ['x-api-key' => $key, 'anthropic-version' => '2026-10-21'], [
                'model'         => $model,
                'max_tokens'    => 400,
                'thinking'      => ['type' => 'disabled'],
                'system'        => $system,
                'messages'      => [['role' => 'user', 'content' => $user]],
                'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
            ]],
            'openai', 'deepseek' => [$provider === 'openai' ? 'https://api.openai.com/v1/responses' : 'https://api.deepseek.com/responses', $bearer, [
                'model'             => $model,
                'max_output_tokens' => 400,
                'reasoning'         => ['effort' => 'none'],
                'instructions'      => $system,
                'input'             => $user,
                'text'              => ['format' => ['type' => 'json_schema', 'name' => 'verdict', 'schema' => $schema, 'strict' => true]],
            ] + ($provider === 'openai' ? ['store' => false] : [])],
            'google' => ['https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent', ['x-goog-api-key' => $key], [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents'          => [['role' => 'user', 'parts' => [['text' => $user]]]],
                'generationConfig'  => [
                    'maxOutputTokens' => 400,
                    'thinkingConfig'  => ['thinkingLevel' => 'MINIMAL'],
                    'responseFormat'  => ['text' => ['mimeType' => 'APPLICATION_JSON', 'schema' => $schema]],
                ],
            ]],
            'mistral' => ['https://api.mistral.ai/v1/chat/completions', $bearer, [
                'model'            => $model,
                'max_tokens'       => 400,
                'reasoning_effort' => 'none',
                'messages'         => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
                'response_format'  => ['type' => 'json_schema', 'json_schema' => ['name' => 'verdict', 'schema' => $schema, 'strict' => true]],
            ]],
        };
    }

    /**
     * The text of the answer, found by its type: a thinking or refusal block can stand before it. '' for a refusal, an
     * answer cut off at the token limit, or a shape we do not know.
     *
     * @param array<mixed> $a
     */
    private static function answer_text(string $provider, array $a): string
    {
        $list = static fn(mixed $value): array => is_array($value) ? array_filter($value, 'is_array') : [];
        $join = static function (array $parts, string $type) use ($list): string {
            $text = '';
            foreach ($list($parts) as $part) {
                if (($type === '' ? empty($part['thought']) : ($part['type'] ?? '') === $type) && is_string($part['text'] ?? null)) {
                    $text .= $part['text'];
                }
            }
            return $text;
        };

        switch ($provider) {
            case 'anthropic':
                return ($a['stop_reason'] ?? '') === 'end_turn' ? $join($list($a['content'] ?? null), 'text') : '';
            case 'openai':
            case 'deepseek':
                $text = '';
                foreach (($a['status'] ?? 'completed') === 'completed' ? $list($a['output'] ?? null) : [] as $item) {
                    $text .= ($item['type'] ?? '') === 'message' ? $join($list($item['content'] ?? null), 'output_text') : '';
                }
                return $text;
            case 'google':
                $first = $list($a['candidates'] ?? null)[0] ?? [];
                return ($first['finishReason'] ?? 'STOP') === 'STOP' && is_array($first['content'] ?? null) ? $join($list($first['content']['parts'] ?? null), '') : '';
            default:
                $first = $list($a['choices'] ?? null)[0] ?? [];
                $text  = is_array($first['message'] ?? null) ? ($first['message']['content'] ?? '') : '';
                return ($first['finish_reason'] ?? 'stop') === 'stop' && is_string($text) ? $text : '';
        }
    }

    /** @param array<mixed> $a */
    private static function sort_error(string $provider, int $status, array $a, string $limit): string
    {
        $all = strtolower((string) wp_json_encode($a));
        $has = static fn(string ...$marks): bool => array_filter($marks, static fn(string $mark): bool => str_contains($all, $mark)) !== [];

        if (in_array($status, [401, 402, 403], true)) {
            return 'refused';
        }
        if ($status === 429) {
            return $has('credit_balance_exhausted', 'insufficient_quota', 'billing_not_active', 'spend_limit', 'usage_limit_exceeded', 'quota_exceeded', 'monthly limit')
                || ($provider === 'mistral' && $limit === '0') ? 'refused' : 'busy';
        }
        if ($status === 408 || $status === 409 || $status >= 500 || $status < 400) {
            return 'busy';
        }

        // A 400 is mostly about this one request. These sentences and codes are about the account.
        return $has('credit balance is too low', 'you have reached your specified', 'api_key_invalid', 'api key not valid', 'enable billing', 'anthropic-workspace-id')
            ? 'refused' : 'rejected';
    }

    /** @param array<mixed> $a */
    private static function error_text(array $a): string
    {
        $error = $a['error'] ?? $a;
        foreach (is_array($error) ? ['message', 'detail', 'msg'] : [] as $name) {
            if (is_string($error[$name] ?? null)) {
                return $error[$name];
            }
        }

        return is_string($error) ? $error : '';
    }

    /** For people: short, plain, and without the key (OpenAI repeats a part of it in its answer to a wrong one). */
    private static function clean(string $text, string $key): string
    {
        $text = str_replace($key, '…', Phrases::whole($text));
        $text = (string) preg_replace('/\b(?:sk|key|AIza)[-_A-Za-z0-9*.]{6,}/', '…', $text);

        if (strlen($key) >= 16) { // a part of it, from the start or the end
            $text = (string) preg_replace('/\S*(?:' . preg_quote(substr($key, 0, 6), '/') . '|' . preg_quote(substr($key, -6), '/') . ')\S*/', '…', $text);
        }

        return mb_substr(trim(sanitize_text_field($text)), 0, 300);
    }
}
