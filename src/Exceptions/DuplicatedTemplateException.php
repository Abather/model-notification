<?php

namespace Abather\ModelNotification\Exceptions;

use Throwable;

class DuplicatedTemplateException extends ModelNotificationException
{
    public function __construct(
        string $model,
        string $key,
        string $lang,
        string $channel,
        ?Throwable $previous = null,
        ?string $receiver = null
    ) {
        $message = sprintf(
            'Template already exists for model "%s" with key "%s", language "%s", and channel "%s".',
            $model,
            $key,
            $lang,
            $channel
        );

        if ($receiver !== null) {
            $message = rtrim($message, '.').sprintf(', for receiver "%s".', $receiver);
        }

        parent::__construct($message, 409, $previous);
    }
}
