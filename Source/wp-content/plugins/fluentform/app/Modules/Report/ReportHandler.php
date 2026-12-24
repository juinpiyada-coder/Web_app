<?php

namespace FluentForm\App\Modules\Report;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

class ReportHandler
{
    protected $app;
    
    public function register($app)
    {
        $this->app = $app;
        $app->addAction('fluentform/render_report', [$this, 'renderReport']);
    }

    public function renderReport()
    {
        $this->app->view->render('admin.modern_reports', []);
    }
}
