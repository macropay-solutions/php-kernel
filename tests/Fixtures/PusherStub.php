<?php

namespace Pusher;

// the SDK is only suggested: a stand-in with the auth methods the broadcaster calls
if (!\class_exists(Pusher::class)) {
    class Pusher
    {
        public function __construct(string $key, string $secret, string $appId)
        {
        }

        public function authorizeChannel(string $channel, string $socketId): string
        {
            return '{"auth":"key:signature"}';
        }
    }
}
