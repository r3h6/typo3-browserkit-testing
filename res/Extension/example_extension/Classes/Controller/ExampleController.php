<?php

declare(strict_types=1);

namespace R3H6\ExampleExtension\Controller;

use Psr\Log\LoggerAwareTrait;
use GuzzleHttp\RequestOptions;
use Psr\Log\LoggerAwareInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UploadedFileInterface;
use R3H6\ExampleExtension\Dto\UploadForm;
use Symfony\Component\HttpFoundation\Response;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;

class ExampleController extends ActionController implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly MailerInterface $mailer,
    ) {}

    public function redirectAction (): ResponseInterface
    {
        $this->logger->info('Redirect to "show"');
        $this->addFlashMessage('Redirected from ' . __METHOD__);
        return $this->redirect('show');
    }

    public function responseAction (): ResponseInterface
    {
        $uri = $this->uriBuilder->uriFor('show');
        $this->logger->info('Redirect to ' . $uri);
        $this->addFlashMessage('Redirected from ' . __METHOD__);
        return new RedirectResponse($uri);
    }

    /**
     * @phpstan-return never
     */
    public function propagateResponseAction()
    {
        $uri = $this->uriBuilder->uriFor('show');
        $this->logger->info('Redirect to ' . $uri);
        $this->addFlashMessage('Redirected from ' . __METHOD__);
        throw new PropagateResponseException(new RedirectResponse($uri), 1477070964);
    }

    public function redirectWithStatusAction(): ResponseInterface
    {
        return $this->redirectToUri($this->uriBuilder->uriFor('show'), statusCode: Response::HTTP_TEMPORARY_REDIRECT)
            ->withHeader('X-Example', 'foo');
    }

    public function headerAction(): ResponseInterface
    {
        return $this->htmlResponse('header_action')->withHeader('X-Example', 'foo');
    }

    public function showAction(): ResponseInterface
    {
        return $this->htmlResponse();
    }

    public function apiAction(): ResponseInterface
    {
        $url = 'https://jsonplaceholder.typicode.com/posts';
        $options = [
            RequestOptions::JSON => [
                'title' => 'TYPO3',
                'body' => 'Inspire people to share',
                'userId' => 1,
            ]
        ];
        $response = $this->requestFactory->request($url, 'POST', $options);
        return $this->htmlResponse((string) $response->getBody());
    }


    public function uploadAction(?UploadForm $uploadForm = null): ResponseInterface
    {
        $this->view->assign('uploadForm', $uploadForm);
        return $this->htmlResponse();
    }

    public function counterAction(int $count = 0, string $message = '', array $options = [], string $color = '', array $topics = []): ResponseInterface
    {
        $this->view->assignMultiple([
            'count' => $count,
            'message' => $message,
            'options' => implode(',', $options),
            'color' => $color,
            'topics' => implode(',', $topics),
        ]);
        return $this->htmlResponse();
    }

    public function requestEchoAction(): ResponseInterface
    {
        $uploadedFiles = $this->request->getUploadedFiles();
        $fileNames = [];
        array_walk_recursive($uploadedFiles, static function (UploadedFileInterface $file) use (&$fileNames): void {
            $fileNames[] = $file->getClientFilename();
        });
        $values = [
            'request-method' => $this->request->getMethod(),
            'request-content-type' => $this->request->getHeaderLine('Content-Type'),
            'request-parsed-body' => json_encode($this->request->getParsedBody()),
            'request-body' => (string)$this->request->getBody(),
            'request-uploaded-files' => implode(',', $fileNames),
        ];
        $html = '';
        foreach ($values as $id => $value) {
            $html .= '<pre id="' . $id . '">' . htmlspecialchars((string)$value) . '</pre>';
        }
        return $this->htmlResponse($html);
    }

    public function mailAction(): ResponseInterface
    {
        $mail = new MailMessage();
        $mail
            ->from('sender@example.com')
            ->to('recipient@example.com')
            ->subject('Example mail')
            ->text('Hello from the example extension')
            ->html('<p>Hello from the example extension</p>');
        $mail->getHeaders()->addTextHeader('X-Example', 'foo');
        $this->mailer->send($mail);
        return $this->htmlResponse('mail_sent');
    }

    public function httpStatusAction(): ResponseInterface
    {
        return $this->htmlResponse('http_bad_request')->withStatus(Response::HTTP_BAD_REQUEST);
    }
}
