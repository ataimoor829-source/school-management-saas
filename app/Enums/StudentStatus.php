<?php

namespace App\Enums;

enum StudentStatus: string
{
    case Active = 'active';
    case Left = 'left';
    case Graduated = 'graduated';
    case StruckOff = 'struck_off';  // removed for non-payment / long absence
}
