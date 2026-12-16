<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * @return list<array{text: string}>
     */
    protected function minAnswerOptionsPayload(): array
    {
        return [
            ['text' => 'Ontevreden'],
            ['text' => 'Tevreden'],
        ];
    }

    /**
     * @return list<array{text: string}>
     */
    protected function defaultAnswerOptionsPayload(): array
    {
        return [
            ['text' => 'Zeer ontevreden'],
            ['text' => 'Ontevreden'],
            ['text' => 'Tevreden'],
            ['text' => 'Zeer tevreden'],
        ];
    }
}
