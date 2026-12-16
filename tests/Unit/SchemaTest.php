<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use JsonSchema\Validator as JsonSchemaValidator;
use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Catalog\CatalogException;
use Se7enxweb\ForkExponential\Catalog\Validator;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class SchemaTest extends TestCase
{
    public function testBundledListMatchesTheJsonSchema(): void
    {
        $errors = $this->schemaErrors((string) file_get_contents(Catalog::defaultPath()));

        self::assertSame([], $errors);
    }

    public function testBundledListPassesTheBuiltInValidator(): void
    {
        $data = json_decode((string) file_get_contents(Catalog::defaultPath()), true);

        self::assertSame([], (new Validator())->validate($data));
    }

    /**
     * Each broken sample must be rejected by the JSON Schema and by the built-in validator alike.
     */
    public function testBothValidatorsRejectTheSameMistakes(): void
    {
        $samples = [
            'version' => static function (array &$d): void {
                $d['version'] = 2;
            },
            'owner' => static function (array &$d): void {
                $d['owner'] = 'not a login';
            },
            'extra key' => static function (array &$d): void {
                $d['repositories'][0]['stars'] = 5;
            },
            'empty description' => static function (array &$d): void {
                $d['repositories'][0]['description'] = '';
            },
            'branch' => static function (array &$d): void {
                $d['repositories'][0]['default_branch'] = 'bad branch';
            },
            'required type' => static function (array &$d): void {
                $d['repositories'][0]['required'] = 'yes';
            },
            'upstream' => static function (array &$d): void {
                $d['repositories'][0]['upstream'] = 'no-slash';
            },
            'source' => static function (array &$d): void {
                $d['repositories'][0]['sources'] = ['made-up'];
            },
        ];
        foreach ($samples as $label => $break) {
            $data = Fixtures::catalogData();
            $break($data);
            self::assertNotSame([], $this->schemaErrors((string) json_encode($data)), $label . ' (schema)');
            self::assertNotSame([], (new Validator())->validate($data), $label . ' (validator)');
        }
    }

    public function testRulesBeyondTheSchema(): void
    {
        $data = Fixtures::catalogData();
        $data['repositories'][1]['group'] = 'unlisted';
        $data['repositories'][2]['name'] = 'EXPONENTIAL';

        $errors = (new Validator())->validate($data);

        self::assertSame([
            '/repositories/1/group: must be one of /groups',
            '/repositories/2/name: "EXPONENTIAL" is already listed at /repositories/0',
        ], $errors);
        $this->expectException(CatalogException::class);
        Catalog::fromArray($data);
    }

    public function testValidateCommand(): void
    {
        [$code, $out] = Fixtures::run(new FakeHttpClient(), ['validate'], null);
        self::assertSame(0, $code, $out);
        self::assertStringContainsString('PASS:', $out);

        $broken = sys_get_temp_dir() . '/fork-exponential-broken-' . getmypid() . '.json';
        file_put_contents($broken, '{"version": 1, "owner": "x", "groups": [], "repositories": []}');
        [$code, $out] = Fixtures::runRaw(new FakeHttpClient(), ['validate', '--data=' . $broken, '--json']);
        self::assertSame(1, $code);
        self::assertSame(['/groups: must be a non-empty array'], json_decode($out, true)['errors']);
    }

    /**
     * @return list<string>
     */
    private function schemaErrors(string $json): array
    {
        $validator = new JsonSchemaValidator();
        $data = json_decode($json);
        $schemaPath = realpath(dirname(Catalog::defaultPath()) . '/official-repos.schema.json');
        self::assertIsString($schemaPath);
        $validator->validate($data, (object) ['$ref' => 'file://' . $schemaPath]);

        return array_map(
            static fn (array $e): string => $e['property'] . ': ' . $e['message'],
            $validator->getErrors()
        );
    }
}
