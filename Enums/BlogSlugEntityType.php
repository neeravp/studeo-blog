<?php

declare(strict_types=1);

namespace Studeo\Blog\Enums;

enum BlogSlugEntityType: string
{
    case Category = 'category';
    case Tag = 'tag';
    case Post = 'post';
}
