<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Tests\Unit\Wp;

use FormBuilder\Currency;
use FormBuilder\Form;
use FormBuilder\Problem;
use FormBuilder\Visibility;
use FormBuilder\Wp\Entries;
use FormBuilder\Wp\EntriesPage;
use FormBuilder\Wp\Forms;
use FormBuilder\Wp\Plugin;
use FormBuilder\Wp\Sending;
use FormBuilder\Wp\Uploads;
use PHPUnit\Framework\Attributes\DataProvider;

final class UploadsTest extends WordPressTestCase
{
    private const PDF = "%PDF-1.4\n%%EOF\n";
    private const FIELD = ['id' => 1, 'type' => 'upload', 'label' => 'Plan', 'files' => 2];

    /** @var list<string> */
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
        add_filter('wp_redirect', '__return_false');
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        unset($_SERVER['CONTENT_LENGTH']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        foreach (['wp_redirect', 'formbuilder_files', 'wp_die_handler', 'admin_post_' . EntriesPage::FILE, 'admin_post_' . EntriesPage::DELETE] as $hook) {
            remove_all_filters($hook);
        }
        array_map(unlink(...), array_filter($this->made, is_file(...)));
    }

    public function testAFileIsKeptGivenToTheOwnerAndDeletedWithItsEntry(): void
    {
        $id = Forms::add('Order', [self::FIELD]);
        $this->send($id, ['Plan "A" é.pdf' => self::PDF]);
        $entry = Entries::of($id)[0];
        [$name] = $entry->files();
        $path = Uploads::path($name);

        self::assertSame(['Plan "A" é.pdf'], $entry->answers[1]['answers']);
        self::assertNotNull($path);
        self::assertStringEqualsFile($path, self::PDF);
        self::assertStringEqualsFile(dirname($path) . '/.htaccess', "Require all denied\n");
        $_GET = ['entry' => (string) $entry->id, 'field' => '1', 'at' => '0'];
        self::assertSame(self::PDF, self::printed('admin_post_' . EntriesPage::FILE));

        $_POST = ['entry' => (string) $entry->id, '_wpnonce' => wp_create_nonce(EntriesPage::DELETE . $entry->id)];
        do_action('admin_post_' . EntriesPage::DELETE);
        self::assertNull(Uploads::path($name));
    }

    public function testNobodyElseGetsIt(): void
    {
        $id = Forms::add('Order', [self::FIELD]);
        $this->send($id, ['plan.pdf' => self::PDF]);
        wp_set_current_user(0);
        add_filter('wp_die_handler', static fn(): \Closure => static function (string $message): never {
            throw new \RuntimeException($message);
        });
        $_GET = ['entry' => (string) Entries::of($id)[0]->id, 'field' => '1', 'at' => '0'];

        $this->expectExceptionMessage('This file is not there.');
        do_action('admin_post_' . EntriesPage::FILE);
    }

    public function testOnlyItsOwnNamesAreLookedUp(): void
    {
        self::assertNull(Uploads::path('.htaccess'));
        self::assertNull(Uploads::path('../../../wp-config.php'));
    }

    /** @param array<string, string> $files */
    #[DataProvider('refused')]
    public function testWhatIsRefused(array $files, Problem $expected, int $error = 0): void
    {
        $form = Form::read(['fields' => [self::FIELD]]);
        $uploads = new Uploads($form, $this->files($files, $error));

        self::assertSame([1 => $expected], $uploads->problems(new Visibility($form, $uploads->names(), new Currency('CAD'))));
    }

    /** @return iterable<string, array{0: array<string, string>, 1: Problem, 2?: int}> */
    public static function refused(): iterable
    {
        yield 'too many' => [['a.pdf' => self::PDF, 'b.pdf' => self::PDF, 'c.pdf' => self::PDF], Problem::TooMany];
        yield 'too large for PHP' => [['a.pdf' => self::PDF], Problem::TooLarge, UPLOAD_ERR_INI_SIZE];
        yield 'only half there' => [['a.pdf' => self::PDF], Problem::File, UPLOAD_ERR_PARTIAL];
        yield 'a program' => [['a.php' => '<?php echo 1;'], Problem::File];
        yield 'a program called a picture' => [['a.jpg' => '<?php echo 1;'], Problem::File];
        yield 'another kind' => [['a.txt' => 'text'], Problem::File];
    }

    public function testNothingChosen(): void
    {
        $form = Form::read(['fields' => [self::FIELD, ['id' => 2, 'type' => 'text']]]);

        self::assertSame([1 => []], (new Uploads($form, $this->files(['' => ''], UPLOAD_ERR_NO_FILE)))->names());
        self::assertSame([1 => []], (new Uploads($form, []))->names());
    }

    public function testAFieldThatIsNotShownTakesNothing(): void
    {
        $id = Forms::add('Order', [['id' => 2, 'type' => 'text'], self::FIELD + ['conditions' => ['rules' => [['field' => 2, 'operator' => 'is', 'value' => 'yes']]]]]);
        $this->send($id, ['a.php' => '<?php echo 1;']);

        self::assertSame([[]], array_map(static fn(\FormBuilder\Entry $entry): array => $entry->files(), Entries::of($id)));
    }

    public function testWhatCannotBeKeptIsNotLeftBehind(): void
    {
        $id = Forms::add('Order', [self::FIELD]);
        $folder = sys_get_temp_dir() . '/formbuilder-' . bin2hex(random_bytes(4));
        add_filter('formbuilder_files', static fn(): string => $folder);
        $_FILES = $this->files(['a.pdf' => self::PDF, 'b.pdf' => self::PDF]);
        $form = Form::read(['fields' => [self::FIELD]]);
        $uploads = new Uploads($form, $_FILES);
        unlink($this->made[1]);

        self::assertNull($uploads->keep(new Visibility($form, $uploads->names(), new Currency('CAD'))));
        self::assertSame([], glob("{$folder}/????????????????????????????????"));

        add_filter('query', static fn(string $query): string => str_starts_with($query, 'INSERT') ? '' : $query);
        $this->send($id, ['a.pdf' => self::PDF]);
        self::assertSame([], glob("{$folder}/????????????????????????????????"));
        self::assertStringContainsString('could not be saved', do_shortcode("[formbuilder id={$id}]"));
        array_map(unlink(...), ["{$folder}/.htaccess", "{$folder}/index.html"]);
        rmdir($folder);
    }

    public function testAFolderNobodyCanWriteTo(): void
    {
        $id = Forms::add('Order', [self::FIELD]);
        add_filter('formbuilder_files', static fn(): string => __FILE__ . '/files');
        $this->send($id, ['a.pdf' => self::PDF]);

        self::assertSame([], Entries::of($id));
        self::assertStringContainsString('could not be saved', do_shortcode("[formbuilder id={$id}]"));
    }

    public function testTheVisitorHearsWhatWentWrong(): void
    {
        $id = Forms::add('Order', [self::FIELD]);
        $this->send($id, ['a.php' => '<?php echo 1;']);
        $html = do_shortcode("[formbuilder id={$id}]");

        self::assertStringContainsString('Please choose your files again.', $html);
        self::assertStringContainsString('enctype="multipart/form-data"', $html);
    }

    public function testMoreThanPhpTakes(): void
    {
        $id = Forms::add('Order', [self::FIELD]);
        Plugin::boot();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_LENGTH'] = '99999999';

        self::assertStringContainsString('Your files are too large together', do_shortcode("[formbuilder id={$id}]"));
    }

    /** @param array<string, string> $files */
    private function send(int $form, array $files): void
    {
        $_FILES = $this->files($files);
        $_POST = [Sending::BUTTON => (string) $form];
        Plugin::boot();
        do_action('template_redirect');
        remove_all_filters('query');
    }

    /**
     * @param array<string, string> $files what is in them, by their name
     *
     * @return array<string, array<string, array<int, list<int|string>>>> as PHP gives them
     */
    private function files(array $files, int $error = 0): array
    {
        $paths = array_map(function (string $text): string {
            $path = (string) tempnam(sys_get_temp_dir(), 'upload');
            file_put_contents($path, $text);

            return $this->made[] = $path;
        }, array_values($files));

        return [Uploads::NAME => ['name' => [1 => array_keys($files)], 'tmp_name' => [1 => $paths], 'size' => [1 => array_map(strlen(...), array_values($files))], 'error' => [1 => array_fill(0, count($files), $error)]]];
    }

    /** @param non-empty-string $hook */
    private static function printed(string $hook): string
    {
        ob_start();
        do_action($hook);

        return (string) ob_get_clean();
    }
}
