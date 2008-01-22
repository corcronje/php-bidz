<?php
require_once dirname(__FILE__) . '/../../classes/Money.php';

class BidzMoneyTest extends PHPUnit_Framework_TestCase
{
    public function testParsesRandWithoutUsingFloatingPoint()
    {
        $this->assertEquals('125075', BidzMoney::parseZar('1250.75'));
    }

    public function testFormatsIntegerCentsWithThousandsSeparators()
    {
        $this->assertEquals('R 1,250.75', BidzMoney::formatZar('125075'));
    }

    public function testKeepsUnsignedBigIntegerAmountsAsDecimalStrings()
    {
        $cents = BidzMoney::parseZar('184467440737095516.15');
        $this->assertEquals('18446744073709551615', $cents);
        $this->assertEquals('R 184,467,440,737,095,516.15', BidzMoney::formatZar($cents));
    }

    public function testRejectsAmountsWithMoreThanTwoDecimalPlaces()
    {
        try {
            BidzMoney::parseZar('10.005');
            $this->fail('An amount with fractions of a cent must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertTrue(true);
        }
    }

    public function testRejectsAmountsOutsideIntegerStorageRange()
    {
        $tooLarge = '184467440737095516.16';
        try {
            BidzMoney::parseZar($tooLarge);
            $this->fail('An amount outside the integer range must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertTrue(true);
        }
    }
}
?>
