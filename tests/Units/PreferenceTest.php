<?php

/**
 * -------------------------------------------------------------------------
 * Order plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Order.
 *
 * Order is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * Order is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Order. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2009-2023 by Order plugin team.
 * @license   GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/pluginsGLPI/order
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Order\Tests\Units;

use GlpiPlugin\Order\Tests\OrderTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PluginOrderPreference;
use Session;
use User;

final class PreferenceTest extends OrderTestCase
{
    public static function signatureProvider(): iterable
    {
        // {login} is the login of the current user; "tech" is another user
        yield 'own signature' => ['{login}.png', true];
        yield 'own signature, other case' => ['{LOGIN}.PNG', true];
        yield 'shared signature' => ['direction.png', true];
        yield 'signature of another user' => ['tech.png', false];
        yield 'signature of another user, other case' => ['Tech.png', false];
        yield 'not an image' => ['{login}.odt', false];
        yield 'no name' => ['.png', false];
        yield 'another directory' => ['../{login}.png', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('signatureProvider')]
    public function testIsUsableSignature(string $filename, bool $expected): void
    {
        $this->login();

        $login    = (string) $_SESSION['glpiname'];
        $filename = str_replace(['{login}', '{LOGIN}'], [$login, strtoupper($login)], $filename);

        $this->assertSame($expected, PluginOrderPreference::isUsableSignature($filename));
    }

    public function testTheSignatureOfAnotherUserIsNotSaved(): void
    {
        $this->login();

        $preference = new PluginOrderPreference();
        $id = $preference->addDefaultPreference(Session::getLoginUserID());

        $this->assertTrue($preference->update(['id' => $id, 'sign' => 'tech.png']));
        $this->assertTrue($preference->getFromDB($id));
        $this->assertSame('', $preference->fields['sign']);

        // Own and shared signatures stay usable
        foreach ([$_SESSION['glpiname'] . '.png', 'direction.png'] as $sign) {
            $this->assertTrue($preference->update(['id' => $id, 'sign' => $sign]));
            $this->assertTrue($preference->getFromDB($id));
            $this->assertSame($sign, $preference->fields['sign']);
        }
    }

    public function testThePreferencesOfAnotherUserAreNotShown(): void
    {
        $this->login();

        $preference = new PluginOrderPreference();
        $others_id  = $preference->addDefaultPreference(getItemByTypeName(User::class, 'tech', true));
        $own_id     = $preference->addDefaultPreference(Session::getLoginUserID());

        ob_start();
        $shown = $preference->showForm($others_id);
        $output = ob_get_clean();
        $this->assertFalse($shown);
        $this->assertSame('', $output);

        ob_start();
        $shown = $preference->showForm($own_id);
        $output = ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString("name='sign'", $output);
    }
}
