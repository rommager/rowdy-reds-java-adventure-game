<?php

namespace Engine;

/** Sends tablet code to the Java runner service (engine/runner). */
final class HttpJavaRunner implements JavaRunner
{
    public function __construct(private string $url)
    {
    }

    public function run(array $request): array
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nConnection: close",
            'content' => http_build_query($request),
            'timeout' => 20,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($this->url, false, $context);
        $answer = $body === false ? null : json_decode($body, true);
        if (!isset($answer['status'])) {
            throw new \RuntimeException('The Java runner did not answer. ' . substr((string) $body, 0, 200));
        }
        return $answer;
    }
}
