<?php

namespace App\Domains\Inbox\Enums;

enum MessageSenderType: string
{
    case Contact = 'contact';
    case Ai = 'ai';
    case Human = 'human';
    case System = 'system';
}
