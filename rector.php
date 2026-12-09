<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;

/*
 * Modernisation automatique du code : vendor/bin/rector process --dry-run pour voir les changements.
 * Pas de règles de mise en forme (coding style) : seulement types, code mort, qualité, PHP récent,
 * Symfony et Doctrine.
 */
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withSkip([
        __DIR__.'/src/Kernel.php',
        // strict_types sur tout le projet changerait la coercition des scalaires : à faire à la main.
        SafeDeclareStrictTypesRector::class,
    ])
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        doctrineCodeQuality: true,
        symfonyCodeQuality: true,
    )
    ->withAttributesSets(symfony: true, doctrine: true)
    ->withComposerBased(doctrine: true, symfony: true)
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
