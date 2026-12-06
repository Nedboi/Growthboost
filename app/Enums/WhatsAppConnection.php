<?php

namespace App\Enums;

enum WhatsAppConnection: int 
{
    use EnumTrait;


    case MANUAL_TOKEN           = 0;


}
