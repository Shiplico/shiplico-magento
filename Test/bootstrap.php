<?php

declare(strict_types=1);

use Magento\Framework\Code\Generator\Io;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\ObjectManager\Code\Generator\Factory;
use Magento\Framework\TestFramework\Unit\Autoloader\FactoryGenerator;
use Magento\Framework\TestFramework\Unit\Autoloader\GeneratedClassesAutoloader;

require dirname(__DIR__) . '/vendor/autoload.php';

// Magento writes the factories, such as RawFactory, when the code asks for them.
$folder = sys_get_temp_dir() . '/shiplico-magento-generated';
spl_autoload_register([new GeneratedClassesAutoloader([new FactoryGenerator()], new Io(new File(), $folder)), 'load']);
