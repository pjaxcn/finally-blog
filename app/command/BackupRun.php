<?php

namespace app\command;

use app\service\BackupService;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

/**
 * 命令行备份：php think backup:run [--type=full]
 */
class BackupRun extends Command
{
    protected function configure()
    {
        $this->setName('backup:run')
            ->addOption('type', null, Option::VALUE_OPTIONAL, 'db 或 full', 'full')
            ->setDescription('生成数据库/完整备份并清理过期文件');
    }

    protected function execute(Input $input, Output $output)
    {
        $type = $input->getOption('type') === 'db' ? 'db' : 'full';

        try {
            $file = BackupService::build($type);
            Db::name('backups')->insert([
                'filename'    => $file['name'],
                'size'        => $file['size'],
                'type'        => $file['type'],
                'create_time' => date('Y-m-d H:i:s'),
            ]);
            $removed = BackupService::cleanup();

            $output->writeln('[OK] ' . $file['name'] . ' (' . round($file['size'] / 1024, 1) . ' KB)'
                . ($removed > 0 ? '，清理过期 ' . $removed . ' 个' : ''));
            return 0;
        } catch (\Throwable $e) {
            $output->writeln('[FAIL] ' . $e->getMessage());
            return 1;
        }
    }
}
