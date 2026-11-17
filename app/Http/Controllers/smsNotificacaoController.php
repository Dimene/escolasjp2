<?php

namespace App\Http\Controllers;

use App\Services\TwilioService;
use Illuminate\Http\Request;

class smsNotificacaoController extends Controller
{
    protected $twilio;

    public function __construct(TwilioService $twilio)
    {
        $this->twilio = $twilio;
    }

    public function index()
    {
        return view('mensagems-index');
    }

    public function whatsappIndex()
    {
        return view('whatsapp-index');
    }

    public function enviarWhatsapp(Request $request)
    {
        $numero = $this->normalizarNumeroWhatsApp($request->input('numero'));
        $mensagem = trim((string) $request->input('mensagem', ''));

        if ($numero === '' || $mensagem === '') {
            return redirect()->back()->withErrors([
                'numero' => 'Informe o número e a mensagem.',
            ]);
        }

        $link = 'https://wa.me/' . $numero . '?text=' . urlencode($mensagem);

        return redirect()->away($link);
    }

    protected function normalizarNumeroWhatsApp(?string $numero): string
    {
        if (empty($numero)) {
            return '';
        }

        $numero = preg_replace('/\D+/', '', $numero);

        if ($numero === null) {
            return '';
        }

        if (str_starts_with($numero, '00')) {
            $numero = substr($numero, 2);
        }

        if (strlen($numero) > 0 && $numero[0] === '0') {
            $numero = substr($numero, 1);
        }

        return $numero;
    }

    public function sendSms(Request $request)
    {
        $to = $request->input('to');
        $message = $request->input('message');

        $this->twilio->sendSms($to, $message);

        return response()->json(['status' => 'Message Sent!']);
    }

    public function receive(Request $request)
    {
        $from = $request->input('From');
        $body = $request->input('Body');

        \Log::info('Received SMS from ' . $from . ': ' . $body);

        $response = new \SimpleXMLElement('<Response></Response>');
        $response->addChild('Message', 'Thanks for your message!');

        return response($response->asXML(), 200)->header('Content-Type', 'text/xml');
    }
}
