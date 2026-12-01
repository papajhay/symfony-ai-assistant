<?php

declare(strict_types=1);

namespace App\Tests\Template;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class ChatAttachmentLimitMarkupTest extends TestCase
{
    public function testPositiveAttachmentLimitIsPassedToTheStimulusControllerElement(): void
    {
        $projectDir = dirname(__DIR__, 2);
        $configuration = Yaml::parseFile($projectDir.'/config/services.yaml');
        $limit = $configuration['parameters']['pdf.max_files_per_message'] ?? 0;
        self::assertGreaterThanOrEqual(1, $limit);
        self::assertSame('%pdf.max_files_per_message%', $configuration['services']['App\\Service\\Pdf\\ChatAttachmentService']['arguments']['$maxFilesPerMessage']);

        $controller = file_get_contents($projectDir.'/src/Controller/ChatController.php');
        self::assertIsString($controller);
        self::assertStringContainsString("'max_pdf_files' => \$parameters->get('pdf.max_files_per_message')", $controller);

        $template = file_get_contents($projectDir.'/templates/chat/index.html.twig');
        self::assertIsString($template);
        self::assertSame(1, preg_match('/<div class="layout"(?:(?!>).)*data-controller="chat"(?:(?!>).)*>/s', $template, $controllerElement));
        self::assertStringContainsString('data-chat-max-files-value="{{ max_pdf_files }}"', $controllerElement[0]);
        self::assertStringContainsString('data-chat-max-file-size-value="{{ max_pdf_size }}"', $controllerElement[0]);
        self::assertSame(1, preg_match('/<form class="composer"[^>]*>/', $template, $composerForm));
        self::assertStringNotContainsString('data-chat-max-files-value', $composerForm[0]);
        self::assertStringContainsString('type="file" accept="application/pdf,.pdf" multiple', $template);
        self::assertStringContainsString('data-chat-target="attachments"', $template);

        $stimulus = file_get_contents($projectDir.'/assets/controllers/chat_controller.js');
        self::assertIsString($stimulus);
        self::assertStringContainsString('chooseFiles()', $stimulus);
        self::assertStringContainsString('removeAttachment(event)', $stimulus);
        self::assertStringContainsString("body.append('pdfs[]', file)", $stimulus);
    }
}
