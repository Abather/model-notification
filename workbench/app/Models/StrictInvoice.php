<?php

namespace Workbench\App\Models;

use Abather\ModelNotification\Contracts\Notifier;
use Abather\ModelNotification\Notifier as NotifierTrait;
use Illuminate\Database\Eloquent\Model;

class StrictInvoice extends Model implements Notifier
{
    use NotifierTrait;

    protected $table = 'invoices';

    protected $fillable = [
        'id',
        'amount',
        'file',
        'client_id',
    ];

    /**
     * Variables this model explicitly exposes to templates.
     */
    public static array $templateVariables = [
        'id',
        'amount',
        'created_at',
        'client->name',
        'formattedAmount()',
    ];

    public function formattedAmount(): string
    {
        return '$' . number_format($this->amount, 2);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
