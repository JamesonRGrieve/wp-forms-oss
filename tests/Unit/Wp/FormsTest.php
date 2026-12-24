<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Wp\Forms;

final class FormsTest extends WordPressTestCase
{
    public function testAFormComesBackAsItWasStored(): void
    {
        $id = Forms::add('Say "hello"', [['id' => 1, 'type' => 'text', 'label' => 'C:\\new "folder" é']]);

        self::assertSame('Say "hello"', Forms::find($id)?->title);
        self::assertSame('C:\\new "folder" é', Forms::find($id)->fields[1]->label);
    }

    public function testOnlyPublishedForms(): void
    {
        $id = Forms::add('Draft', []);
        wp_update_post(['ID' => $id, 'post_status' => 'draft']);
        $page = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'A page']);

        self::assertSame([null, null, null], [Forms::find($id), Forms::find($page), Forms::find(0)]);
    }
}
