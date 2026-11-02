@echo off
php -d opcache.enable_cli=0 vendor/phpunit/phpunit/phpunit --colors=never > full_tests_out.txt 2>&1
