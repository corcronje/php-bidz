Bidz tests
==========

The test cases use PHPUnit 3.2.0, released 19 November 2007. Its PEAR package
metadata requires PHP 5.1.4 or newer, so PHP 5.2 is within its declared
minimum. The matching source release is included in vendor/phpunit-3.2.0.
It is the upstream source commit
fc16a5394cee38c66a6bb3ba17e501ff22b4f42b in the PHPUnit repository.
The package metadata identifies its license as the BSD License; the applicable
three-clause terms are in ../licenses/PHPUnit-3.2.0-BSD.TXT.

Run an individual test from the project directory with:

    php -d include_path=".:tests/vendor/phpunit-3.2.0" tests/vendor/phpunit-3.2.0/pear-phpunit tests/unit/MoneyTest.php

The PHP build must include the DOM, PCRE, Reflection and SPL extensions. These
are development tools and are not required to serve the auction application.
Do not point application tests at a production database.
