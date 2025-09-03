<?php

namespace App\Logger;

enum LogLevel: int
{
    case All = 0;
    case INFO = 1;
    case WARN = 2;
    case ERR = 3;
    case SUCCESS = 4;
}