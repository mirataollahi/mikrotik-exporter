<?php

namespace App\Enums;

/**
 * Running application mode
 */
enum RunningMode
{
    /**
     * Production running mode have better performance,lighter and less logs in terminal
     */
    case PRODUCTION;

    /**
     * Development running mode have full logs and event trance using only in develop or testing purpose
     */
    case DEVELOPMENT;
}