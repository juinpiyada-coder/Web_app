<?php

namespace FluentForm\App\Modules\Payments;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

class PaymentLogos
{
    /**
     * URL of a shipped gateway logo, versioned so an update replaces a cached copy.
     *
     * @param string $file File name under img/payment/.
     * @return string
     */
    public static function url($file)
    {
        return add_query_arg('ver', FLUENTFORM_VERSION, fluentFormMix('img/payment/' . $file));
    }
}
