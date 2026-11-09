<?php

namespace App;

enum ReviewInteractionKind: string
{
    case Like = 'like';
    case Share = 'share';
    case Favorite = 'favorite';
}
