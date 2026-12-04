<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TableMedia
{
    public const PLAYER_CHANNELS = ['table', 'monastery', 'church', 'cemetery', 'library', 'laboratory'];

    public static function voiceChannels(?string $seat): array
    {
        return empty($seat) ? ['table'] : self::PLAYER_CHANNELS;
    }

    public function connect(int $roomId, string $channel, int $userId, string $name, bool $canPublish, bool $hidden = false, bool $storyteller = false): array
    {
        $video = $channel === 'video';
        return [
            'url' => config('services.livekit.url'),
            'token' => $this->sign([
                'sub' => (string) $userId,
                'name' => $name,
                'metadata' => $storyteller ? 'storyteller' : '',
                'video' => [
                    'room' => "table-{$roomId}-{$channel}",
                    'roomJoin' => true,
                    'hidden' => $hidden,
                    'canPublish' => $canPublish,
                    'canPublishSources' => $canPublish ? [$video ? 'camera' : 'microphone'] : [],
                    'canSubscribe' => true,
                    'canPublishData' => false,
                    'canUpdateOwnMetadata' => $video,
                ],
            ]),
        ];
    }

    public function disconnect(int $roomId, int $userId, array $channels): void
    {
        $server = config('services.livekit.server_url');
        if (!$server || !$channels) {
            return;
        }

        try {
            $responses = Http::pool(function (Pool $pool) use ($server, $roomId, $userId, $channels) {
                foreach ($channels as $channel) {
                    $room = "table-{$roomId}-{$channel}";
                    $token = $this->sign(['video' => ['room' => $room, 'roomAdmin' => true]]);
                    $pool->as($channel)->timeout(3)->withToken($token)->post(
                        rtrim($server, '/').'/twirp/livekit.RoomService/RemoveParticipant',
                        ['room' => $room, 'identity' => (string) $userId],
                    );
                }
            });
            foreach ($responses as $response) {
                if ($response instanceof \Throwable) {
                    throw $response;
                }
                if ($response->status() !== 404) {
                    $response->throw();
                }
            }
        } catch (\Throwable $error) {
            Log::warning('LiveKit participant removal failed', ['room' => $roomId, 'user' => $userId, 'error' => $error->getMessage()]);
        }
    }

    public function resetSpectatorVoice(int $roomId, int $userId): void
    {
        $channel = \Illuminate\Support\Facades\Cache::pull("voice:active:{$roomId}:{$userId}");
        $this->disconnect($roomId, $userId, array_filter(['table', $channel]));
    }

    private function sign(array $claims): string
    {
        $key = config('services.livekit.key');
        $secret = config('services.livekit.secret');
        abort_unless($key && $secret && config('services.livekit.url'), 503, 'Медиасервер пока не настроен.');
        $encode = static fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $header = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $encode(json_encode(['iss' => $key, 'exp' => time() + 30, ...$claims], JSON_THROW_ON_ERROR));
        return $header.'.'.$payload.'.'.$encode(hash_hmac('sha256', $header.'.'.$payload, $secret, true));
    }
}
