<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Mail\Mailable;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Excel as ExcelExcel;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Exports\QuizReportExport;

class QuizReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public $attempts;
    public $user;
    public string $batchName;
    public string $quizName;
    public string $type;

    public function __construct($attempts, $user, $batchName, $quizName, string $type)
    {
        $this->attempts = $attempts;
        $this->user = $user;
        $this->batchName = $batchName;
        $this->quizName = $quizName;
        $this->type = $type;
    }

    public function build()
    {
        $mail = $this->subject('Quiz Report')
            ->view('emails.quiz-report', [
                'user' => $this->user
            ]);

        // ✅ Excel
        if ($this->type === 'excel') {
            $excel = Excel::raw(
                new QuizReportExport(collect($this->attempts)),
                ExcelExcel::XLSX
            );

            $mail->attachData(
                $excel,
                'Quiz_Report.xlsx',
                ['mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            );
        }

        // ✅ PDF
        if ($this->type === 'pdf') {
            $pdf = Pdf::loadView('reports.quiz.pdf', [
                'attempts' => collect($this->attempts),
                'batchName' => $this->batchName,
                'quizName' => $this->quizName
            ])->setPaper('a4', 'landscape');

            $mail->attachData(
                $pdf->output(),
                'Quiz_Report.pdf',
                ['mime' => 'application/pdf']
            );
        }

        return $mail;
    }
}
