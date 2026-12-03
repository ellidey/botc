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
        return match ($seat) {
            null, '' => ['table', 'spectators'],
            'storyteller' => [...self::PLAYER_CHANNELS, 'spectators'],
            default => self::PLAYER_CHANNELS,
        };
    }

    public function connect(int $roomId, string $channel, int $userId, string $name, bool $canPublish): array
    {
        $video = $channel === 'video';
        return [
            'url' => config('services.livekit.url'),
            'token' => $this->sign([
                'sub' => (string) $userId,
                'name' => $name,
                'video' => [
                    'room' => "table-{$roomId}-{$channel}",
                    'roomJoin' => true,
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
