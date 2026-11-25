<?php

namespace App;

enum OrderStatus: string
{
    case PENDING = 'pending';
    case PROCESSED = 'processed';

}
