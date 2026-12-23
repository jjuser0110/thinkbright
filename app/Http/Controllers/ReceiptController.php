<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Spatie\Browsershot\Browsershot;
use Illuminate\Http\Request;
use App\Models\Account;
use App\Models\RunningNo;
use App\Models\PrintRecord;
use Carbon\Carbon;
use \NumberFormatter;

class ReceiptController extends Controller
{
    /** Bill items that can go on a receipt, with the name shown when choosing them. */
    public const ITEMS = [
        'tuition' => 'Tuition',
        'tuition_extra' => 'TT Add',
        'one_to_one' => '1-to-1 Class',
        'secondary' => 'Secondary Class',
        'food' => 'Bath & Lunch',
        'transport' => 'Transport',
        'transport_extra' => 'Transport Add',
        'deposit' => 'Deposit',
        'material' => 'Material',
        'registration' => 'Registration',
        'extra' => 'Extra',
        'extra_2' => 'Extra 2',
    ];

    /** Receipts now live on the monthly account page: open that month (old links keep working). */
    public function index(Request $request)
    {
        $when = Carbon::parse($request->input('month_filter') ?: now()->format('Y-m').'-01');
        $month = \App\Models\AccountMonth::where('month', $when->month)->where('year', $when->year)->orderByDesc('id')->first();

        return $month ? redirect()->route('account_month.edit', $month) : redirect()->route('account_month.index');
    }

    public function pdfDetails(Request $request){
        $account = Account::find($request->account_id);
        [$invoice_data, $field] = self::receiptData($account, (array) $request->selected_field, $request->extra_desc, $request->extra_desc_2);

        PrintRecord::create(['account_id'=>$account->id,'content'=>$field]);

        return $invoice_data;
    }

    /**
     * What goes on a receipt for these bill items (also used for parents' downloads). Gives the
     * receipt a number the first time. Returns [receipt data, "Item,Item," for the print record].
     */
    /** Give a bill its receipt number the first time (YYYYMM + running number). It keeps it after that. */
    public static function assignNumber(Account $account): string
    {
        if (isset($account->receipt_no)) {
            return $account->receipt_no;
        }
        $now = Carbon::now();
        $running_no = RunningNo::where('year', $now->year)->where('month', $now->month)->first()
            ?? RunningNo::create(['year' => $now->year, 'month' => $now->month, 'increment_no' => 1]);
        $receipt_no = $running_no->year.sprintf('%02d', $running_no->month).sprintf('%04d', $running_no->increment_no);
        $account->update(['receipt_no' => $receipt_no]);
        $running_no->update(['increment_no' => $running_no->increment_no + 1]);

        return $receipt_no;
    }

    public static function receiptData(Account $account, array $fields, ?string $extraDesc = null, ?string $extraDesc2 = null): array
    {
        $now=Carbon::now();
        self::assignNumber($account);
        
        $item = [];
        $total = 0;
        $field = "";
        foreach($fields as $row){
            switch ($row) {
                case "tuition":
                  $item_name= "Tuition Fees";
                  break;
                case "tuition_extra":
                  $item_name = "TT Add";
                  break;
                case "one_to_one":
                  $item_name = "1-to-1 Class";
                  // Lessons of the month, e.g. "1-to-1 Class (BI 5 lessons)", then ones with no make-up taken
                  // off, e.g. " - no make-up BI 16 Jan 2027 -RM55.00".
                  if ($account->student && $account->month) {
                      $classes = collect(\App\Support\FeeBreakdown::for($account->student, (int) $account->month->year, (int) $account->month->month)['one_to_one'] ?? [])
                          ->filter(fn ($l) => $l['lessons'])->map(fn ($l) => $l['subject'].' '.$l['lessons'].' '.($l['lessons'] > 1 ? 'lessons' : 'lesson'))->implode(', ');
                      $item_name .= $classes !== '' ? " ($classes)" : '';
                      foreach (\App\Models\MakeupLesson::deductionLines($account->student->id, (int) $account->month->year, (int) $account->month->month) as $d) {
                          $item_name .= ' - no make-up '.$d['subject'].' '.$d['date'].' -RM'.number_format($d['amount'], 2);
                      }
                  }
                  break;
                case "secondary":
                  $item_name = "Secondary Class";
                  // The subjects of that month, e.g. "Secondary Class (Maths, Science)".
                  if ($account->student && $account->month) {
                      // With lessons counted: "Secondary Class (BM 5 lessons)".
                      $subjects = collect(\App\Support\FeeBreakdown::for($account->student, (int) $account->month->year, (int) $account->month->month)['secondary'] ?? [])
                          ->map(fn ($l) => isset($l['lessons']) ? $l['subject'].' '.$l['lessons'].' '.($l['lessons'] == 1 ? 'lesson' : 'lessons') : $l['subject'])->unique()->implode(', ');
                      $item_name .= $subjects !== '' ? " ($subjects)" : "";
                      // Lessons with no make-up taken off, e.g. " - no make-up Maths 03 Mar -RM40.00".
                      foreach (\App\Models\SecondaryMakeup::deductionsFor($account->student->id, (int) $account->month->year, (int) $account->month->month) as $d) {
                          $item_name .= ' - '.__('no make-up').' '.$d['subject'].' '.$d['date']->format('d M').' -RM'.number_format($d['amount'], 2);
                      }
                  }
                  break;
                case "food":
                    $item_name = "Bath & Lunch";
                  break;
                case "transport":
                    $item_name = "Transport";
                  break;
                case "transport_extra":
                    $item_name = "Transport Add";
                  break;
                case "deposit":
                    $item_name = "Deposit";
                  break;
                case "material":
                    $item_name = "Material";
                  break;
                case "registration":
                    $item_name = "Registration";
                  break;
                case "extra":
                    $item_name = "Extra";
                    if($extraDesc!=''){
                        $item_name = $extraDesc;
                    }
                  break;
                case "extra_2":
                    $item_name = "Extra 2";
                    if($extraDesc2!=''){
                        $item_name = $extraDesc2;
                    }
                  break;
                default:
                    $item_name = "Wrong";
            }
            if(in_array($row, ['tuition', 'transport'], true) && $account->student && $account->month){
                // Days off of last month marked after that bill was paid, e.g. " - leave credit Dec 2026 (3 days) -RM39.12".
                $fee = \App\Support\FeeBreakdown::for($account->student, (int) $account->month->year, (int) $account->month->month)[$row === 'tuition' ? 'daycare' : 'transport'] ?? null;
                if($note = \App\Support\FeeBreakdown::creditNote($fee)){
                    $item_name .= ' - '.$note;
                }
            }
            if($row==="food" && $account->food>0){
                // Bath & Lunch, Bath, Lunch and Tea break: one line each, single ones with their dates.
                $lines = \App\Support\FeeBreakdown::foodLines($account);
                foreach($lines as $line){
                    $item[] = ['item_name'=>$line['name'],'cost'=>number_format($line['cost'],2,'.','')];
                    $total+=$line['cost'];
                }
                foreach(array_unique(array_column($lines,'service')) as $key){
                    $field.=\App\Support\FeeBreakdown::FOOD[$key].",";
                }
            } elseif($account->$row>0){
                $data = ['item_name'=>$item_name,'cost'=>$account->$row];
                $total+=$account->$row;
                array_push($item,$data);
                $field.=$item_name.",";
            }
        }
        if ((float) $account->credit > 0 && $item && $total > 0) {
            // Deductions the services could not take (service stopped, or more than this month), at most
            // what this receipt's items add up to.
            $credit = round(min((float) $account->credit, $total), 2);
            $item[] = ['item_name' => 'Credit (deductions carried)', 'cost' => number_format(-$credit, 2, '.', '')];
            $total -= $credit;
        }
        $f = new NumberFormatter("en", NumberFormatter::SPELLOUT);

        $dateee = date_create($account->month->year."/".$account->month->month."/01");
        $getMonthWord = date_format($dateee,"M");
        $invoice_data = [
            'student_name'=>$account->student->name,
            'receipt_no'=>$account->receipt_no,
            'header'=>($account->branch ?? new \App\Models\Branch)->documentHeader(),
            'for'=>$getMonthWord." ".$account->month->year,
            'date_print'=>$now->format('Y-m-d'),
            'item'=>$item,
            'total'=>$total,
            'total_english' =>'RINGGIT MALAYSIA '.strtoupper($f->format($total)).' ONLY',
        ];

        return [$invoice_data, $field];
    }

    public function create()
    {
        return view('school.create');
    }

    public function store(Request $request)
    {
        School::create($request->all());
        
        return redirect()->route('school.index');
    }

    public function edit(School $school)
    {
        return view('school.create')->with('school',$school);
    }

    public function update(Request $request, School $school)
    {
        $school->update($request->all());
        
        return redirect()->route('school.index');
    }

    public function destroy(School $school)
    {
        $school->delete();

        return redirect()->route('school.index');
    }
   
}
