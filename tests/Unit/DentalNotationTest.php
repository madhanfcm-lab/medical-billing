<?php

namespace Tests\Unit;

use App\Support\DentalNotation;
use PHPUnit\Framework\TestCase;

class DentalNotationTest extends TestCase
{
    public function test_there_are_32_permanent_and_20_primary_teeth_all_unique(): void
    {
        $all = DentalNotation::all();
        $this->assertCount(52, $all);
        $this->assertCount(52, array_unique($all));
        $this->assertCount(32, array_filter($all, fn ($t) => ! DentalNotation::isPrimary($t)));
        $this->assertCount(20, array_filter($all, fn ($t) => DentalNotation::isPrimary($t)));
    }

    public function test_validity_follows_fdi(): void
    {
        foreach (['11', '28', '38', '48', '51', '55', '65', '75', '85'] as $t) {
            $this->assertTrue(DentalNotation::isValid($t), $t);
        }
        foreach (['10', '19', '29', '56', '66', '76', '86', '90', '1', '116', 'ab', ''] as $t) {
            $this->assertFalse(DentalNotation::isValid($t), $t);
        }
        $this->assertFalse(DentalNotation::isValid(16));   // numbers must arrive as strings
    }

    public function test_names_and_shapes(): void
    {
        $this->assertSame('Upper right first molar (16)', DentalNotation::name('16'));
        $this->assertSame('Lower left canine (33)', DentalNotation::name('33'));
        $this->assertSame('Lower right primary second molar (85)', DentalNotation::name('85'));
        $this->assertSame('molar', DentalNotation::shape('18'));
        $this->assertSame('premolar', DentalNotation::shape('24'));
        $this->assertSame('canine', DentalNotation::shape('43'));
        $this->assertSame('incisor', DentalNotation::shape('51'));
        $this->assertSame('molar', DentalNotation::shape('74'));
        $this->assertTrue(DentalNotation::isUpper('26'));
        $this->assertFalse(DentalNotation::isUpper('46'));
    }

    public function test_normalize_drops_invalid_and_duplicates_and_sorts(): void
    {
        $this->assertSame(['16', '17', '26'], DentalNotation::normalize(['26', '16', 'x', '16', '99', 17]));
        $this->assertSame([], DentalNotation::normalize(null));
    }
}
