<?php

namespace App\Controllers;

use App\Libraries\ChatService;
use CodeIgniter\HTTP\ResponseInterface;

/** Global chat API. The client polls GET /api/chat?after=<last id> every few seconds. */
class Chat extends WdController
{
    public function poll(): ResponseInterface
    {
        if (! $this->allow('chatpoll:' . $this->me()['id'], 40, 60)) {
            return $this->json(['error' => 'Slow down.'], 429);
        }

        return $this->json((new ChatService())->poll(max(0, (int) $this->request->getGet('after'))));
    }

    public function send(): ResponseInterface
    {
        $body = $this->request->getJSON(true)['body'] ?? $this->request->getPost('body');
        $res  = (new ChatService())->post($this->me(), $this->sub()['plan'], is_string($body) ? $body : '');

        return $res['ok'] ? $this->json(['ok' => true, 'message' => $res['message']]) : $this->json(['ok' => false, 'error' => $res['error']], 422);
    }

    public function report(int $messageId): ResponseInterface
    {
        $reason = $this->request->getJSON(true)['reason'] ?? $this->request->getPost('reason');
        $ok     = (new ChatService())->report($this->me(), $messageId, is_string($reason) ? $reason : null);

        return $this->json(['ok' => $ok], $ok ? 200 : 404);
    }
}
