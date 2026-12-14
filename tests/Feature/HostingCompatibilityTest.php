<?php

namespace Tests\Feature;

use App\Support\DatabaseCompatibility as C;
use PHPUnit\Framework\TestCase;

class HostingCompatibilityTest extends TestCase
{
    public function test_mariadb_requires_explicit_trial_and_supported_version(): void
    {
        $this->assertFalse(C::supported('11.4.13-MariaDB-cll-lve-log'));
        $this->assertTrue(C::supported('11.4.13-MariaDB-cll-lve-log', true));
        $this->assertTrue(C::supported('5.5.5-11.4.13-MariaDB', true));
        $this->assertFalse(C::supported('10.4.32-MariaDB', true));
        $this->assertTrue(C::supported('8.4.13'));
        $this->assertFalse(C::supported('8.0.15'));
    }

    public function test_check_ddl_changes_only_drop_syntax_on_mariadb(): void
    {
        $sql = 'ALTER TABLE users DROP CHECK users_role_ck, ADD CONSTRAINT users_role_ck CHECK (role IN (1,2))';
        $this->assertSame($sql, C::checkDdl($sql, false));
        $this->assertSame(str_replace('DROP CHECK', 'DROP CONSTRAINT', $sql), C::checkDdl($sql, true));
    }

    public function test_case_sensitive_regex_checks_keep_negative_character_checks(): void
    {
        $sql = "REGEXP_LIKE(mobile, '^[+][1-9][0-9]{7,14}$', 'c') AND NOT REGEXP_LIKE(mobile, '[^+0-9]', 'c')";
        $this->assertSame($sql, C::checkExpression($sql, false));
        $this->assertSame("(mobile REGEXP BINARY '^[+][1-9][0-9]{7,14}$') AND NOT (mobile REGEXP BINARY '[^+0-9]')", C::checkExpression($sql, true));
        $this->assertSame("(CONVERT(identifier USING utf8mb4) REGEXP BINARY '^[a-f0-9]{32}$')", C::checkExpression("REGEXP_LIKE(CONVERT(identifier USING utf8mb4), '^[a-f0-9]{32}$', 'c')", true));
        $this->assertStringContainsString('REGEXP BINARY', C::usernameCheck(true));
        $this->assertStringContainsString('REGEXP_LIKE', C::usernameCheck(false));
    }
}
