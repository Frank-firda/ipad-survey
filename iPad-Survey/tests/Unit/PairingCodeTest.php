<?php

namespace Tests\Unit;

use App\Support\PairingCode;
use PHPUnit\Framework\TestCase;

class PairingCodeTest extends TestCase
{
    public function test_normalize_uppercases_trims_and_folds_whitespace_and_dashes(): void
    {
        $this->assertSame('FIR-82K9-PQ4M', PairingCode::normalize('  fir-82k9-pq4m  '));
        $this->assertSame('FIR-82K9-PQ4M', PairingCode::normalize('F I R - 8 2 K 9 - P Q 4 M'));
        $this->assertSame('FIR-82K9-PQ4M', PairingCode::normalize("fir-82k9-\tpq4m"));
        $this->assertSame('FIR-82K9-PQ4M', PairingCode::normalize('FIR--82K9--PQ4M'));
        $this->assertSame('FIR-82K9-PQ4M', PairingCode::normalize("FIR\u{2013}82K9\u{2014}PQ4M"));
        $this->assertSame('', PairingCode::normalize(null));
        $this->assertSame('', PairingCode::normalize(['FIR-82K9-PQ4M']));
    }
}
