<?php

defined('TYPO3') or die();

(static function (): void {
    // Every plugin configured in ext_localconf.php needs a CType registration, TYPO3 v14 fails to render it otherwise.
    $plugins = [
        'Show',
        'Redirect',
        'Response',
        'Propagate',
        'Api',
        'Upload',
        'HttpStatus',
        'Counter',
        'RedirectWithStatus',
        'Header',
        'RequestEcho',
        'Mail',
    ];
    foreach ($plugins as $plugin) {
        \TYPO3\CMS\Extbase\Utility\ExtensionUtility::registerPlugin(
            'ExampleExtension',
            $plugin,
            $plugin . ' plugin'
        );
    }
})();
