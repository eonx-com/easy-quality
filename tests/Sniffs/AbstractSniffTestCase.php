<?php

declare(strict_types=1);

namespace EonX\EasyQuality\Tests\Sniffs;

use PHPUnit\Framework\Attributes\DataProvider;
use Symplify\EasyCodingStandard\FixerRunner\Application\FixerFileProcessor;
use Symplify\EasyCodingStandard\Parallel\ValueObject\Bridge;
use Symplify\EasyCodingStandard\SniffRunner\Application\SniffFileProcessor;
use Symplify\EasyCodingStandard\SniffRunner\ValueObject\Error\CodingStandardError;
use Symplify\EasyCodingStandard\Testing\PHPUnit\AbstractCheckerTestCase;
use Symplify\EasyCodingStandard\ValueObject\Configuration;

abstract class AbstractSniffTestCase extends AbstractCheckerTestCase
{
    private const string SPLIT_LINE_REGEX = "#-----\r?\n#";

    protected FixerFileProcessor $fixerFileProcessor;

    protected SniffFileProcessor $sniffFileProcessor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixerFileProcessor = $this->make(FixerFileProcessor::class);
        $this->sniffFileProcessor = $this->make(SniffFileProcessor::class);
    }

    /**
     * @return iterable<array{filePath: string, errors?: array<int, array{line: int, code: string}>}>
     *
     * @see testFile
     */
    abstract public static function provideFixtures(): iterable;

    /**
     * @param array<int, array{line: int, code: string}>|null $expectedErrors
     */
    #[DataProvider('provideFixtures')]
    public function testFile(string $filePath, ?array $expectedErrors = null): void
    {
        [$inputFilePath, $expectedContents] = $this->arrangeInputFile($filePath);

        [$processedFileContent, $sniffFileProcessorResult] = $this->processInputFile($inputFilePath);

        self::assertEquals($expectedContents, $processedFileContent);
        $this->checkSniffErrors($inputFilePath, $sniffFileProcessorResult, $expectedErrors);
    }

    /**
     * @param array{file_diffs?: \Symplify\EasyCodingStandard\ValueObject\Error\FileDiff[], coding_standard_errors?: \Symplify\EasyCodingStandard\SniffRunner\ValueObject\Error\CodingStandardError[]} $sniffFileProcessorResult
     * @param array<int, array{line: int, code: string}>|null $expectedErrors
     */
    protected function checkSniffErrors(
        string $filePath,
        array $sniffFileProcessorResult,
        ?array $expectedErrors = null,
    ): void {
        $expectedErrors ??= [];
        if (isset($sniffFileProcessorResult[Bridge::CODING_STANDARD_ERRORS])) {
            foreach ($sniffFileProcessorResult[Bridge::CODING_STANDARD_ERRORS] as $errorKey => $error) {
                foreach ($expectedErrors as $expectedErrorKey => $expectedError) {
                    if (
                        $error->getLine() === $expectedError['line']
                        && $error->getCheckerClass() === $expectedError['code']
                    ) {
                        unset(
                            $expectedErrors[$expectedErrorKey],
                            $sniffFileProcessorResult[Bridge::CODING_STANDARD_ERRORS][$errorKey],
                        );

                        continue 2;
                    }
                }
            }

            if (\count($sniffFileProcessorResult[Bridge::CODING_STANDARD_ERRORS]) > 0) {
                self::fail(\sprintf(
                    "Found errors that were not expected in file %s:\n %s",
                    $filePath,
                    \implode(
                        ', ',
                        \array_map(
                            static function (CodingStandardError $error): string {
                                return '- Line: ' . $error->getLine()
                                    . ', Error: ' . $error->getCheckerClass() . "\n";
                            },
                            $sniffFileProcessorResult[Bridge::CODING_STANDARD_ERRORS],
                        ),
                    ),
                ));
            }
        }

        if (\count($expectedErrors) > 0) {
            self::fail(\sprintf(
                "Expected errors were not found in file %s:\n %s",
                $filePath,
                \implode(
                    ', ',
                    \array_map(
                        static function (array $error): string {
                            return '- Line: ' . $error['line'] . ', Error: ' . $error['code'] . "\n";
                        },
                        $expectedErrors,
                    ),
                ),
            ));
        }
    }

    /**
     * @return array{string, string}
     */
    private function arrangeInputFile(string $filePath): array
    {
        $contents = \preg_split(self::SPLIT_LINE_REGEX, $this->readFile($filePath));
        if ($contents === false) {
            self::fail(\sprintf('Cannot split the fixture file "%s".', $filePath));
        }

        $inputContents = $contents[0];
        $expectedContents = $contents[1] ?? $inputContents;

        $inputDirectory = \sys_get_temp_dir() . '/ecs_tests';
        if (\is_dir($inputDirectory) === false && \mkdir($inputDirectory, 0777, true) === false) {
            self::fail(\sprintf('Cannot create the directory "%s".', $inputDirectory));
        }

        $inputFilePath = $inputDirectory . '/' . \md5($inputContents) . '.php';
        if (\file_put_contents($inputFilePath, $inputContents) === false) {
            self::fail(\sprintf('Cannot write the file "%s".', $inputFilePath));
        }

        return [$inputFilePath, $expectedContents];
    }

    /**
     * @return array{string, array{file_diffs?: \Symplify\EasyCodingStandard\ValueObject\Error\FileDiff[], coding_standard_errors?: \Symplify\EasyCodingStandard\SniffRunner\ValueObject\Error\CodingStandardError[]}}
     */
    private function processInputFile(string $inputFilePath): array
    {
        if ($this->fixerFileProcessor->getCheckers() !== []) {
            $this->fixerFileProcessor->processFile($inputFilePath, new Configuration(isFixer: true));

            return [$this->readFile($inputFilePath), []];
        }

        if ($this->sniffFileProcessor->getCheckers() !== []) {
            $sniffFileProcessorResult = $this->sniffFileProcessor->processFile(
                $inputFilePath,
                new Configuration(isFixer: true),
            );

            return [$this->readFile($inputFilePath), $sniffFileProcessorResult];
        }

        self::fail('No fixers nor sniffers were found. Register them in your config.');
    }

    private function readFile(string $filePath): string
    {
        $contents = \file_get_contents($filePath);
        if ($contents === false) {
            self::fail(\sprintf('Cannot read the file "%s".', $filePath));
        }

        return $contents;
    }
}
