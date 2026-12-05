<?php

declare(strict_types=1);

namespace Studeo\Blog\Enums;

enum BlogAbility: string
{
    case CategoryCreate = 'blog.category.create';
    case CategoryUpdate = 'blog.category.update';
    case CategoryDelete = 'blog.category.delete';
    case CategoryPin = 'blog.category.pin';
    case CategoryEnable = 'blog.category.enable';
    case TagCreate = 'blog.tag.create';
    case TagUpdate = 'blog.tag.update';
    case TagDelete = 'blog.tag.delete';
    case PostCreate = 'blog.post.create';
    case PostUpdate = 'blog.post.update';
    case PostDelete = 'blog.post.delete';
    case PostPublish = 'blog.post.publish';
    case PostPin = 'blog.post.pin';
    case PostLock = 'blog.post.lock';
    case PostEnable = 'blog.post.enable';
    case PostReact = 'blog.post.react';
    case PostFlag = 'blog.post.flag';
    case PostModerate = 'blog.post.moderate';
    case CommentCreate = 'blog.comment.create';
    case CommentUpdate = 'blog.comment.update';
    case CommentDelete = 'blog.comment.delete';
    case CommentReact = 'blog.comment.react';
    case CommentFlag = 'blog.comment.flag';
    case CommentModerate = 'blog.comment.moderate';
    case UserSuspend = 'blog.user.suspend';
}
