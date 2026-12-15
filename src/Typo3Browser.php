<?php

declare(strict_types=1);

namespace R3H6\Typo3BrowserkitTesting;

use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Symfony\Component\BrowserKit\AbstractBrowser;
use Symfony\Component\BrowserKit\HttpBrowser;
use Symfony\Component\BrowserKit\Request;
use Symfony\Component\BrowserKit\Response;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Symfony\Component\CssSelector\Exception\SyntaxErrorException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\UploadedFile as Typo3UploadedFile;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\PersistenceManagerInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * @template-extends AbstractBrowser<Request, HttpFoundationResponse>
 */
final class Typo3Browser extends AbstractBrowser
{
    /** @var array<string, string> */
    private array $pendingFileUploads = [];
    private static int $snapshotCount = 0;

    public function __construct(
        private readonly WebTestCase $testCase,
        private ?InternalRequestContext $context = null,
        private readonly bool $createSnapshots = false,
    ) {
        parent::__construct();
    }

    public function getTestCase(): WebTestCase
    {
        return $this->testCase;
    }

    public function setDefaultContext(?InternalRequestContext $context): void
    {
        $this->context = $context;
    }

    public function findElement(string $selector, ?string $context = null): Crawler
    {
        $crawler = $context ? $this->crawler->filter($context) : $this->crawler;

        if ($this->isValidCssSelector($selector)) {
            $nodes = $crawler->filter($selector);
            if ($nodes->count() > 0) {
                return $nodes;
            }
        }
        $nodes = $crawler->selectLink($selector);
        if ($nodes->count() > 0) {
            return $nodes;
        }
        $nodes = $crawler->selectButton($selector);
        if ($nodes->count() > 0) {
            return $nodes;
        }
        $nodes = $crawler->selectImage($selector);
        if ($nodes->count() > 0) {
            return $nodes;
        }
        // Find by label text by xpath
        $literal = Crawler::xpathLiteral($selector);
        $nodes = $crawler->filterXPath('//label[contains(normalize-space(.), ' . $literal . ')]');
        if ($nodes->count() > 0) {
            return $nodes;
        }
        // Find input/textarea/select by name attribute
        $nodes = $crawler->filterXPath('descendant-or-self::*[(self::input[not(@type="hidden")] or self::textarea or self::select) and @name=' . $literal . ']');
        if ($nodes->count() > 0) {
            return $nodes;
        }

        throw new \RuntimeException('Could not find element with selector/text: ' . $selector);
    }

    private function isValidCssSelector(string $selector): bool
    {
        try {
            (new CssSelectorConverter())->toXPath($selector);
            return true;
        } catch (SyntaxErrorException) {
            return false;
        }
    }

    public function clickButton(Crawler|string $selector, array $values = []): Crawler
    {
        $nodes = $selector instanceof Crawler ? $selector : $this->findElement($selector);
        $button = $nodes->getNode(0);
        $name = (string)($button->attributes['name']->value ?? '');
        if ($name !== '') {
            $values[$name] = $button->attributes['value']->value ?? '';
        }
        $form = $nodes->form($values);
        return $this->submit($form);
    }

    /**
     * @param string $selector A CSS selector, link text or button text
     * @param string|null $context Optional CSS selector to limit the search context
     */
    public function clickElement(string $selector, ?string $context = null): Crawler
    {
        $nodes = $this->findElement($selector, $context);
        if ($nodes->matches('label')) {
            $nodes = $this->resolveLabelTarget($nodes);
        }
        if ($nodes->matches('a')) {
            $link = $nodes->link();
            return $this->click($link);
        }
        if ($nodes->matches('button, input[type="submit"], input[type="button"], input[type="image"]')) {
            return $this->clickButton($nodes);
        }
        // Handle checkboxes and radio buttons
        if ($nodes->matches('input[type="checkbox"], input[type="radio"]')) {
            $input = $nodes->getNode(0);
            if ($input instanceof \DOMElement) {
                $this->toggleCheckable($input);
            }
            return $nodes;
        }

        return $nodes;
    }

    /**
     * Resolves a label to its associated control: the element referenced by
     * its "for" attribute, otherwise its first labelable descendant.
     * Returns the label itself if it has no associated control.
     */
    private function resolveLabelTarget(Crawler $label): Crawler
    {
        $label = $label->first();
        $for = (string)($label->attr('for') ?? '');
        if ($for !== '') {
            $target = $this->crawler->filterXPath('//*[@id=' . Crawler::xpathLiteral($for) . ']')->first();
            if ($target->count() === 0) {
                throw new \RuntimeException('Could not find element with id "' . $for . '" referenced by label.');
            }
            return $target;
        }
        $control = $label->filter('input:not([type="hidden"]), select, textarea')->first();
        return $control->count() > 0 ? $control : $label;
    }

    private function toggleCheckable(\DOMElement $input): void
    {
        if (strtolower($input->getAttribute('type')) === 'checkbox') {
            if ($input->hasAttribute('checked')) {
                $input->removeAttribute('checked');
            } else {
                $input->setAttribute('checked', 'checked');
            }
            return;
        }

        $this->checkRadio($input);
    }

    private function checkRadio(\DOMElement $input): void
    {
        foreach ($this->findRadioGroup($input) as $radio) {
            $radio->removeAttribute('checked');
        }
        $input->setAttribute('checked', 'checked');
    }

    /**
     * @return iterable<\DOMElement>
     */
    private function findRadioGroup(\DOMElement $radio): iterable
    {
        $name = $radio->getAttribute('name');
        if ($name === '') {
            return [$radio];
        }
        $scope = $radio->ownerDocument;
        for ($parent = $radio->parentNode; $parent !== null; $parent = $parent->parentNode) {
            if ($parent instanceof \DOMElement && strtolower($parent->tagName) === 'form') {
                $scope = $parent;
                break;
            }
        }
        if ($scope === null) {
            return [$radio];
        }
        $xpath = new \DOMXPath($radio->ownerDocument);
        $query = './/input[translate(@type, "RADIO", "radio")="radio" and @name=' . Crawler::xpathLiteral($name) . ']';
        $radios = $xpath->query($query, $scope);

        return $radios === false ? [$radio] : array_filter(
            iterator_to_array($radios),
            static fn(\DOMNode $node): bool => $node instanceof \DOMElement,
        );
    }

    /**
     * Finds a form field by CSS selector, name or label text. A matching
     * label is resolved to its associated control.
     */
    public function findField(string $selector): Crawler
    {
        $nodes = $this->findElement($selector);
        return $nodes->matches('label') ? $this->resolveLabelTarget($nodes) : $nodes;
    }

    /**
     * Selects options of a select field, or checks a radio button of a group,
     * matched by value or text. Other options of the field are deselected.
     *
     * @param string|list<string> $option An array is only allowed for multi-selects
     */
    public function selectOption(string $selector, string|array $option): void
    {
        $field = $this->findField($selector);
        $node = $field->getNode(0);
        if ($node instanceof \DOMElement && strtolower($node->tagName) === 'select') {
            $this->selectOptionsOf($node, $option);
            return;
        }
        if ($node instanceof \DOMElement && $field->matches('input[type="radio"]')) {
            if (is_array($option)) {
                throw new \RuntimeException('Only one radio button of a group can be selected.');
            }
            $this->checkRadio($this->findRadioOption($node, $option));
            return;
        }
        throw new \RuntimeException('Element "' . $selector . '" is neither a select nor a radio button.');
    }

    /**
     * @param string|list<string> $option
     */
    private function selectOptionsOf(\DOMElement $select, string|array $option): void
    {
        if (is_array($option) && !$select->hasAttribute('multiple')) {
            throw new \RuntimeException('Multiple options given for a select without "multiple" attribute.');
        }
        $wanted = (array)$option;
        $found = [];
        foreach ($select->getElementsByTagName('option') as $node) {
            $matches = array_intersect($wanted, [$node->getAttribute('value'), trim($node->textContent)]);
            if ($matches === []) {
                $node->removeAttribute('selected');
                continue;
            }
            $node->setAttribute('selected', 'selected');
            $found = [...$found, ...$matches];
        }
        $missing = array_diff($wanted, $found);
        if ($missing !== []) {
            throw new \RuntimeException('Option "' . implode('", "', $missing) . '" not found.');
        }
    }

    private function findRadioOption(\DOMElement $radio, string $option): \DOMElement
    {
        foreach ($this->findRadioGroup($radio) as $candidate) {
            if ($candidate->getAttribute('value') === $option || $this->labelTextOf($candidate) === $option) {
                return $candidate;
            }
        }
        throw new \RuntimeException('Radio button "' . $option . '" not found.');
    }

    private function labelTextOf(\DOMElement $input): string
    {
        $query = 'ancestor::label';
        if ($input->getAttribute('id') !== '') {
            $query .= ' | //label[@for=' . Crawler::xpathLiteral($input->getAttribute('id')) . ']';
        }
        $labels = (new \DOMXPath($input->ownerDocument))->query($query, $input);
        $label = $labels === false ? null : $labels->item(0);
        return $label === null ? '' : trim((string)preg_replace('/\s+/', ' ', $label->textContent));
    }

    public function setInputValue(string $selector, string|int $value): void
    {
        $nodes = $this->findField($selector);

        /** @var \DOMNode|null $node */
        $node = $nodes->getNode(0);
        if (!($node instanceof \DOMElement)) {
            throw new \RuntimeException('Selected node is not a DOMElement.');
        }

        $tag = strtolower($node->tagName);

        if ($tag === 'input') {
            $type = strtolower($node->getAttribute('type') ?: 'text');
            if ($type === 'checkbox' || $type === 'radio') {
                $stringValue = (string)$value;
                // If value matches input value or truthy, check it; otherwise uncheck.
                if ($stringValue === $node->getAttribute('value') || ($node->getAttribute('value') === '' && (bool)$value)) {
                    $node->setAttribute('checked', 'checked');
                } else {
                    $node->removeAttribute('checked');
                }
            } elseif ($type === 'file') {
                $this->queueFileUpload($node, (string)$value);
            } else {
                $node->setAttribute('value', (string)$value);
            }
            return;
        }

        if ($tag === 'textarea') {
            // Replace text content
            while ($node->firstChild) {
                $node->removeChild($node->firstChild);
            }
            $node->appendChild($node->ownerDocument->createTextNode((string)$value));
            return;
        }

        if ($tag === 'select') {
            $stringValue = (string)$value;
            $options = $node->getElementsByTagName('option');
            foreach ($options as $i => $option) {
                $optionValue = $option->getAttribute('value');
                $optionText = trim($option->textContent ?? '');
                if ($optionValue === $stringValue || $optionText === $stringValue) {
                    $option->setAttribute('selected', 'selected');
                } else {
                    $option->removeAttribute('selected');
                }
            }
            return;
        }

        throw new \RuntimeException('Selected element is not a supported form field (input/textarea/select/option).');
    }

    public function submit(Form $form, array $values = [], array $serverParameters = []): Crawler
    {
        $appliedFields = $this->applyPendingFileUploads($form);
        try {
            return parent::submit($form, $values, $serverParameters);
        } finally {
            $this->forgetAppliedFileUploads($appliedFields);
        }
    }

    /**
     * @param \Symfony\Component\BrowserKit\Request $request
     * @return HttpFoundationResponse
     */
    protected function doRequest(object $request): object
    {
        $typo3Request = (new InternalRequest($request->getUri()))->withMethod($request->getMethod());

        $headers = $this->getHeaders($request);
        foreach ($headers as $name => $value) {
            $typo3Request = $typo3Request->withHeader($name, $value);
        }

        $uploadedFiles = $this->createUploadedFiles($request->getFiles());
        if ($uploadedFiles !== []) {
            $typo3Request = $typo3Request->withUploadedFiles($uploadedFiles);
        }

        if (!\in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $typo3Request = $this->withRequestBody($typo3Request, $request, $uploadedFiles !== []);
        }

        $typo3Request = $typo3Request->withCookieParams($request->getCookies());

        $typo3Context = $this->context ?? new InternalRequestContext();
        $typo3Response = null;
        try {
            $typo3Response = $this->testCase->doFrontendRequest($typo3Request, $typo3Context);
        } finally {
            if ($this->createSnapshots) {
                $this->makeSnapshot($typo3Request, $typo3Response);
            }
        }

        GeneralUtility::makeInstance(PersistenceManagerInterface::class)->persistAll();

        return new HttpFoundationResponse(
            (string)$typo3Response->getBody(),
            $typo3Response->getStatusCode(),
            $typo3Response->getHeaders()
        );
    }

    /**
     * @param \Symfony\Component\HttpFoundation\Response $response
     */
    protected function filterResponse(object $response): Response
    {
        return new Response(
            $response->getContent(),
            $response->getStatusCode(),
            $response->headers->all(),
        );
    }

    private function makeSnapshot(ServerRequestInterface $typo3Request, ?ResponseInterface $typo3Response): void
    {
        $markdown = "# Snapshot\n\n";
        $markdown .= "## Request\n";
        $markdown .= '- **Method:** ' . $typo3Request->getMethod() . "\n";
        $markdown .= '- **URI:** ' . $typo3Request->getUri() . "\n";
        $markdown .= "- **Headers:**\n";
        foreach ($typo3Request->getHeaders() as $name => $value) {
            $markdown .= "    - `$name`: " . implode(', ', $value) . "\n";
        }
        $markdown .= "- **Body:**\n```\n" . $typo3Request->getBody() . "\n```\n";
        $markdown .= "- **Uploaded files:**\n";
        /** @var UploadedFileInterface $file */
        foreach (ArrayUtility::flatten($typo3Request->getUploadedFiles()) as $key =>  $file) {
            $markdown .= "    - `$key=" . $file->getClientFilename() . '` (' . $file->getClientMediaType() . ', ' . $file->getSize() . " bytes)\n";
        }
        $markdown .= "- **Cookies:**\n";
        foreach ($typo3Request->getCookieParams() as $name => $value) {
            $markdown .= "    - `$name`: $value\n";
        }
        $markdown .= "\n## Response\n";
        if ($typo3Response !== null) {
            $markdown .= '- **Status Code:** ' . $typo3Response->getStatusCode() . "\n";
            $markdown .= "- **Headers:**\n";
            foreach ($typo3Response->getHeaders() as $name => $value) {
                $markdown .= "    - `$name`: " . implode(', ', $value) . "\n";
            }
            $markdown .= "- **Body:**\n\n```html\n" . $typo3Response->getBody() . "\n```\n";
        } else {
            $markdown .= '- **Status Code:** N/A' . "\n";
            $markdown .= "- **Headers:** N/A\n";
            $markdown .= "- **Body:** N/A\n";
        }

        // A process wide counter keeps the files of all clients (actors) unique and in request order.
        $fileName = sprintf('%06d-%s.md', ++self::$snapshotCount, $this->testCase->name());
        $path = Environment::getVarPath() . '/typo3-browserkit-testing/' . $fileName;
        GeneralUtility::mkdir_deep(dirname($path));
        GeneralUtility::writeFile($path, $markdown);
    }

    private function queueFileUpload(\DOMElement $node, string $filePath): void
    {
        $name = (string)$node->getAttribute('name');
        if ($name === '') {
            throw new \RuntimeException('File input requires a name attribute.');
        }
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('File for upload is not readable: ' . $filePath);
        }

        $this->pendingFileUploads[$name] = $filePath;
    }

    /**
     * @return string[]
     */
    private function applyPendingFileUploads(Form $form): array
    {
        $applied = [];
        $this->traverseFormFields($form->all(), function (FileFormField $field) use (&$applied): void {
            $name = $field->getName();
            if (!isset($this->pendingFileUploads[$name])) {
                return;
            }
            $field->upload($this->pendingFileUploads[$name]);
            $applied[] = $name;
        });

        return $applied;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function traverseFormFields(array $fields, callable $callback): void
    {
        foreach ($fields as $field) {
            if (\is_array($field)) {
                $this->traverseFormFields($field, $callback);
                continue;
            }
            if ($field instanceof FileFormField) {
                $callback($field);
            }
        }
    }

    /**
     * @param string[] $applied
     */
    private function forgetAppliedFileUploads(array $applied): void
    {
        foreach ($applied as $name) {
            unset($this->pendingFileUploads[$name]);
        }
    }

    private function withRequestBody(InternalRequest $typo3Request, Request $request, bool $hasUploadedFiles): InternalRequest
    {
        $content = (string)$request->getContent();
        if ($content !== '') {
            // The parsed body is left empty, as PHP leaves $_POST empty for non-form content types.
            // Limitation: the testing framework parse_str()s the body of PUT/PATCH/POST/DELETE requests
            // without parsed body, e.g. a JSON POST ends up with ['{"a":1}' => ''] as parsed body.
            return $typo3Request->withBody(Utils::streamFor($content));
        }

        // Multipart requests get the url-encoded fields as body, not a real multipart encoding:
        // TYPO3 reads the parsed body and uploaded files only, and the testing framework would
        // build the very same body from the parsed body anyway.
        $body = http_build_query($this->castFormFields($request->getParameters()), '', '&');
        parse_str($body, $parsedBody);
        $typo3Request = $typo3Request->withBody(Utils::streamFor($body))->withParsedBody($parsedBody);

        if (($body !== '' || $hasUploadedFiles) && !$typo3Request->hasHeader('Content-Type')) {
            $contentType = $hasUploadedFiles ? 'multipart/form-data' : 'application/x-www-form-urlencoded';
            $typo3Request = $typo3Request->withHeader('Content-Type', $contentType);
        }

        return $typo3Request;
    }

    /**
     * @param array<mixed> $fields
     * @return array<mixed>
     */
    private function castFormFields(array $fields): array
    {
        array_walk_recursive($fields, $caster = static function (&$v) use (&$caster) {
            if (\is_object($v)) {
                if ($vars = get_object_vars($v)) {
                    array_walk_recursive($vars, $caster);
                    $v = $vars;
                } elseif ($v instanceof \Stringable) {
                    $v = (string)$v;
                }
            }
        });

        return $fields;
    }

    // {{{ Copied from HttpBrowser

    protected function getHeaders(Request $request): array
    {
        $headers = [];
        foreach ($request->getServer() as $key => $value) {
            $key = strtolower(str_replace('_', '-', $key));
            $contentHeaders = ['content-length' => true, 'content-md5' => true, 'content-type' => true];
            if (str_starts_with($key, 'http-')) {
                $headers[substr($key, 5)] = $value;
            } elseif (isset($contentHeaders[$key])) {
                // CONTENT_* are not prefixed with HTTP_
                $headers[$key] = $value;
            }
        }
        $cookies = [];
        foreach ($this->getCookieJar()->allRawValues($request->getUri()) as $name => $value) {
            $cookies[] = $name . '=' . $value;
        }
        if ($cookies) {
            $headers['cookie'] = implode('; ', $cookies);
        }

        return $headers;
    }

    // }}}

    /**
     * @param array<mixed> $files
     * @return array<mixed>
     */
    private function createUploadedFiles(array $files): array
    {
        $normalized = [];
        foreach ($files as $name => $file) {
            if ($file instanceof Typo3UploadedFile) {
                $normalized[$name] = $file;
                continue;
            }
            if (!\is_array($file)) {
                continue;
            }
            if (isset($file['tmp_name']) && !\is_array($file['tmp_name']) && $file['tmp_name'] === '') {
                continue;
            }
            $result = $this->createUploadedFileFromSpec($file);
            if (\is_array($result) && $result === []) {
                continue;
            }
            $normalized[$name] = $result;
        }

        return $normalized;
    }

    /**
     * @return Typo3UploadedFile|array<mixed>
     */
    private function createUploadedFileFromSpec(array $spec): Typo3UploadedFile|array
    {
        if (!isset($spec['tmp_name'])) {
            return $this->createUploadedFiles($spec);
        }

        if (\is_array($spec['tmp_name'])) {
            $files = [];
            foreach ($spec['tmp_name'] as $key => $tmpName) {
                if ((string)$tmpName === '') {
                    continue;
                }
                $files[$key] = $this->createUploadedFileFromSpec([
                    'tmp_name' => $tmpName,
                    'name' => $spec['name'][$key] ?? null,
                    'type' => $spec['type'][$key] ?? null,
                    'error' => $spec['error'][$key] ?? \UPLOAD_ERR_NO_FILE,
                    'size' => $spec['size'][$key] ?? 0,
                ]);
            }
            return $files;
        }

        $tmpName = (string)$spec['tmp_name'];
        $input = $tmpName !== '' && is_file($tmpName)
            ? $tmpName
            : fopen('php://temp', 'rb+');
        if ($input === false) {
            throw new \RuntimeException('Unable to create temporary stream for uploaded file.');
        }

        return new Typo3UploadedFile(
            $input,
            (int)($spec['size'] ?? 0),
            (int)($spec['error'] ?? \UPLOAD_ERR_NO_FILE),
            isset($spec['name']) ? (string)$spec['name'] : null,
            isset($spec['type']) ? (string)$spec['type'] : null,
        );
    }
}
