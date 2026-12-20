<?php

namespace App\Enums;

enum TaskStatus: string
{
    case InProgress = '進行中';
    case NotStarted = '未着手';
    case Completed = '完了';
    case OnHold = '保留';

    public function isChoosable(): bool
    {
        return $this === self::InProgress || $this === self::NotStarted;
    }
}
