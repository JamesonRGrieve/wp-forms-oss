<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FormBuilder\Wp;

use FormBuilder\Field;
use FormBuilder\FieldType;
use FormBuilder\Form;
use FormBuilder\Problem;
use FormBuilder\Stored;
use FormBuilder\Upload;
use FormBuilder\Visibility;

/**
 * The files visitors send. They are kept under names nobody can guess and without an extension, so that no web server
 * runs or shows them; only the owner gets them, through EntriesPage.
 */
final class Uploads
{
    public const NAME = 'formbuilder_files';
    private const USUAL = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'pdf'];

    /** @var array<int, list<Upload>> by the id of the field, for every field that takes files */
    private array $sent = [];

    /** @param mixed $files as PHP gives them */
    public function __construct(private readonly Form $form, mixed $files)
    {
        $files = array_map(Stored::list(...), Stored::list(Stored::list($files)[self::NAME] ?? []));
        foreach ($form->fields as $id => $field) {
            if ($field->type !== FieldType::Upload) {
                continue;
            }
            $this->sent[$id] = [];
            foreach (Stored::texts(Stored::list($files['name'][$id] ?? [])) as $at => $name) {
                $part = static fn(string $part): string => Stored::text(Stored::list($files[$part][$id] ?? [])[$at] ?? '');
                if (Stored::number($part('error')) !== UPLOAD_ERR_NO_FILE) {
                    $this->sent[$id][] = new Upload(wp_basename(wp_check_invalid_utf8($name, true)), $part('tmp_name'), Stored::number($part('size')), Stored::number($part('error')));
                }
            }
        }
    }

    /** @return array<int, list<string>> what they are called: the answers to the fields that take files */
    public function names(): array
    {
        return array_map(static fn(array $uploads): array => array_map(static fn(Upload $upload): string => $upload->name, $uploads), $this->sent);
    }

    /** @return array<int, Problem> by the id of the field */
    public function problems(Visibility $visibility): array
    {
        $problems = [];
        foreach ($this->sent as $id => $uploads) {
            $problem = $visibility->shows($id) ? self::problem($this->form->fields[$id], $uploads) : null;
            if ($problem !== null) {
                $problems[$id] = $problem;
            }
        }

        return $problems;
    }

    /** @return ?array<int, list<string>> the names under which they are kept; null when that failed, and then none is */
    public function keep(Visibility $visibility): ?array
    {
        $kept = [];
        foreach ($this->sent as $id => $uploads) {
            foreach ($visibility->shows($id) ? $uploads : [] as $upload) {
                $name = self::take($upload->path);
                if ($name === null) {
                    self::delete(array_merge(...array_values($kept)));

                    return null;
                }
                $kept[$id][] = $name;
            }
        }

        return $kept;
    }

    /** @return ?string the name under which a copy of it is kept; null when that failed */
    public static function take(string $path): ?string
    {
        $folder = self::folder();
        $name = bin2hex(random_bytes(16));

        return is_readable($path) && wp_is_writable($folder) && copy($path, "{$folder}/{$name}") ? $name : null;
    }

    /** @return ?string where it is; null when it isn't there */
    public static function path(string $name): ?string
    {
        $path = self::folder() . "/{$name}";

        return preg_match('/^[0-9a-f]{32}$/D', $name) === 1 && is_file($path) ? $path : null;
    }

    /** @param list<string> $names */
    public static function delete(array $names): void
    {
        array_map(wp_delete_file(...), array_filter(array_map(self::path(...), $names), static fn(?string $path): bool => $path !== null));
    }

    /** @return list<string> the extensions a field takes */
    public static function kinds(Field $field): array
    {
        return $field->extensions === [] ? self::USUAL : $field->extensions;
    }

    /** @param list<Upload> $uploads */
    private static function problem(Field $field, array $uploads): ?Problem
    {
        $large = static fn(Upload $upload): bool => in_array($upload->error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $upload->size > wp_max_upload_size();
        // WordPress looks into the file as well: a program that is called holiday.jpg isn't a picture.
        $wrong = static fn(Upload $upload): bool => $upload->error !== UPLOAD_ERR_OK || !in_array(strtolower(Stored::text(wp_check_filetype_and_ext($upload->path, $upload->name)['ext'])), self::kinds($field), true);

        return match (true) {
            count($uploads) > $field->files => Problem::TooMany,
            array_any($uploads, $large) => Problem::TooLarge,
            array_any($uploads, $wrong) => Problem::File,
            default => null,
        };
    }

    /** A site can put them where no web server looks at all. */
    private static function folder(): string
    {
        $folder = Stored::text(apply_filters('formbuilder_files', wp_upload_dir()['basedir'] . '/formbuilder'));
        if (wp_mkdir_p($folder) && !is_file("{$folder}/.htaccess")) {
            file_put_contents("{$folder}/.htaccess", "Require all denied\n");
            file_put_contents("{$folder}/index.html", '');
        }

        return $folder;
    }
}
