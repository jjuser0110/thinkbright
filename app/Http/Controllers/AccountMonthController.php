<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\ExtraReceived;
use App\Models\Food;
use App\Models\Payment;
use App\Models\Salary;
use App\Models\Student;
use App\Models\BankAccount;
use App\Support\BankLedger;
use App\Support\BillRefresh;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AccountMonthController extends Controller
{
    /** Amount columns that make up an account's total. */
    private const AMOUNT_COLUMNS = BillRefresh::AMOUNT_COLUMNS;

    public function index(Request $request)
    {
        $account_month = AccountMonth::with('branch')->where('is_active', 1)->orderBy('id', 'DESC')->get();
        foreach ($account_month as $a) {
            $a->total = $a->accounts->sum('total');
            $a->count = $a->accounts->count();
            $a->paid = $a->accounts->where('paid', '!=', null)->sum('total');
            // Each month only counts its own branch's income and costs.
            $a->extra_received = ExtraReceived::ofBranch($a->branch_id)->where('month', $a->month)->where('year', $a->year)->sum('amount');
            // A paid salary also has an expense row (category salary): it is counted under salary.
            $a->payment = Payment::ofBranch($a->branch_id)->where('month', $a->month)->where('year', $a->year)
                ->where(fn ($q) => $q->whereNull('source_type')->orWhere('source_type', '!=', Salary::class))->sum('amount');
            $a->food = Food::ofBranch($a->branch_id)->where('month', $a->month)->where('year', $a->year)->sum('total');
            $a->salary = Salary::ofBranch($a->branch_id)->where('month', $a->month)->where('year', $a->year)->sum('employer_total_paid');
            $a->outstanding = $a->paid + $a->extra_received - $a->payment - $a->food - $a->salary;
        }

        return view('account_month.index')->with('account_month', $account_month);
    }

    public function create()
    {
        $account_month = AccountMonth::with('branch')->orderBy('id', 'DESC')->get();

        return view('account_month.create')->with('account_month', $account_month);
    }

    public function store(Request $request)
    {
        $array = explode('-', $request->month);
        $request->merge(['month' => $array[1], 'year' => $array[0]]);
        $account_month = AccountMonth::create($request->all());

        if ($request->duplicate_from > 0) {
            // Only copy from a month of the same branch.
            $findaccount = Account::ofBranch($account_month->branch_id)->where('account_month_id', $request->duplicate_from)->get();
            foreach ($findaccount as $acc) {
                $data = ['student_id' => $acc->student_id, 'account_month_id' => $account_month->id];
                foreach (self::AMOUNT_COLUMNS as $col) {
                    $data[$col] = $acc->{$col};
                }
                $data['total'] = $acc->total;
                Account::create($data);
            }
        } else {
            $students = Student::ofBranch($account_month->branch_id)->active()->with('school')->get();
            foreach ($students as $s) {
                $this->createPrefilled($s, $account_month);
            }
        }

        return redirect()->route('account_month.index');
    }

    public function sync(AccountMonth $account_month)
    {
        $added = $this->addMissingStudents($account_month);

        return redirect()->route('account_month.index')
            ->with('success', __(':count new student(s) added to :month.', ['count' => $added, 'month' => $account_month->month.'/'.$account_month->year]));
    }

    /** Rows for active students of the branch who are not on this month yet (past months are left alone). */
    private function addMissingStudents(AccountMonth $account_month): int
    {
        if (BillRefresh::isPast($account_month)) {
            return 0;
        }
        // Rows deleted on purpose count as "have": a student taken off this month is not put back.
        $have = Account::withTrashed()->where('account_month_id', $account_month->id)->pluck('student_id')->all();
        $added = 0;
        foreach (Student::ofBranch($account_month->branch_id)->active()->whereNotIn('id', $have)->get() as $s) {
            $this->createPrefilled($s, $account_month);
            $added++;
        }

        return $added;
    }

    /**
     * Refresh unpaid rows of this month from each student's current enrolment.
     * Only services the student is enrolled in are overwritten.
     */
    public function applyFees(AccountMonth $account_month)
    {
        $updated = BillRefresh::month($account_month, force: true);

        return redirect()->route('account_month.edit', $account_month)
            ->with('success', __('Enrolment fees applied to :count unpaid row(s).', ['count' => $updated]));
    }

    public function destroy(AccountMonth $account_month)
    {
        foreach ($account_month->accounts as $a) {
            $a->delete();
        }
        $account_month->delete();

        return redirect()->route('account_month.index');
    }

    public function destroy_specific_acc(Account $account)
    {
        $account->delete();

        return redirect()->back();
    }

    public function edit(AccountMonth $account_month)
    {
        // Like Payroll: a student added after the month was made gets a row when the sheet is opened.
        $this->addMissingStudents($account_month);
        // Unpaid bills of this month (or later) follow the students' current services and 1-to-1 classes.
        BillRefresh::month($account_month);
        $account_month->load(['accounts.student', 'branch']);
        // Students A to Z, so a name is easy to find.
        $account_month->setRelation('accounts', $account_month->accounts
            ->sortBy(fn ($a) => mb_strtolower($a->student?->name ?? ''))->values());

        $account_month->accounts->load('paidInto.bank');

        return view('account_month.edit', [
            'account_month' => $account_month,
            'bankAccounts' => BankAccount::allBranches()->with('bank')->where('branch_id', $account_month->branch_id)->orderBy('account_name')->get(),
        ]);
    }

    /**
     * Save one cell of the bill table (an amount, the remarks, or the sent / paid tick).
     * Returns the row's new total and its sent / paid dates.
     */
    public function saveCell(Request $request, AccountMonth $account_month)
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer'],
            'field' => ['required', 'string'],
            'value' => ['nullable', 'string', 'max:255'],
        ]);
        $account = $account_month->accounts()->findOrFail($data['account_id']);
        $field = $data['field'];
        $value = $data['value'];

        if (in_array($field, ['paid', 'sent'], true)) {
            $account->update([$field => $value === 'yes' ? Carbon::now() : null]);
            if ($field === 'paid' && $account->paid) {
                ReceiptController::assignNumber($account);   // ticking Paid makes the receipt
            }
            if ($field === 'paid' && ! $account->paid) {
                // Not paid after all: forget where the money went and take it out of the bank account.
                $account->update(['paid_bank_account_id' => null, 'paid_method' => null, 'paid_ref' => null]);
                BankLedger::remove($account);
            }
        } elseif ($field === 'remarks') {
            $account->update(['remarks' => $value]);
        } elseif (in_array($field, self::AMOUNT_COLUMNS, true)) {
            abort_unless($value === null || $value === '' || is_numeric($value), 422, __('Please enter a number.'));
            $account->{$field} = ($value === null || $value === '') ? null : (float) $value;
            $account->total = $this->sumAmounts($account);
            $account->save();
            $this->creditBank($account);
        } else {
            abort(422);
        }

        return [
            'total' => (float) $account->total,
            'paid' => $account->paid ? Carbon::parse($account->paid)->format('d M Y') : null,
            'sent' => $account->sent ? Carbon::parse($account->sent)->format('d M Y') : null,
            'receipt_no' => $account->paid ? $account->fresh()->receipt_no : null,
            'paid_into' => $account->fresh()->paidIntoLabel(),
            'paid_into_short' => $account->fresh()->paidIntoShort(),
        ];
    }

    /**
     * Paid: when, into which bank account (none = cash in hand), how, and a reference. Makes the
     * receipt, and puts the money into that bank account as a deposit linked to this bill.
     */
    public function pay(Request $request, AccountMonth $account_month)
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer'],
            'paid_date' => ['required', 'date', 'before_or_equal:today'],
            'bank_account_id' => ['nullable', 'integer'],
            'paid_method' => ['nullable', 'in:'.implode(',', array_keys(Account::METHODS))],
            'paid_ref' => ['nullable', 'string', 'max:100'],
        ]);
        $account = $account_month->accounts()->findOrFail($data['account_id']);
        $bank = ($data['bank_account_id'] ?? null)
            ? BankAccount::allBranches()->where('branch_id', $account_month->branch_id)->findOrFail($data['bank_account_id']) : null;

        $paid = Carbon::parse($data['paid_date'])->setTimeFrom(now());
        if (\App\Support\FeeBreakdown::tracksLeaveDays()) {
            // The days off this bill takes off (of earlier months), kept so no other bill takes them again.
            $account->leave_days_used = \App\Support\FeeBreakdown::leaveDaysTaken($account->student_id,
                Carbon::create((int) $account_month->year, (int) $account_month->month, 1));
        }
        $account->update(['paid' => $paid, 'paid_bank_account_id' => $bank?->id, 'paid_method' => $data['paid_method'] ?? null, 'paid_ref' => $data['paid_ref'] ?? null]);
        ReceiptController::assignNumber($account);
        $this->creditBank($account->fresh());
        $account = $account->fresh();

        return [
            'total' => (float) $account->total,
            'paid' => $account->paid ? Carbon::parse($account->paid)->format('d M Y') : null,
            'sent' => $account->sent ? Carbon::parse($account->sent)->format('d M Y') : null,
            'receipt_no' => $account->receipt_no,
            'paid_into' => $account->paidIntoLabel(),
            'paid_into_short' => $account->paidIntoShort(),
        ];
    }

    /** Keep the bank deposit of a paid bill in step with the bill (or remove it). */
    private function creditBank(Account $account): void
    {
        if ($account->paid && $account->paid_bank_account_id && (float) $account->total > 0) {
            $month = $account->month;
            $label = $month ? Carbon::create((int) $month->year, (int) $month->month, 1)->format('M Y') : '';
            BankLedger::credit($account, (int) $account->paid_bank_account_id, (float) $account->total, Carbon::parse($account->paid)->toDateString(),
                trim(__('Bill payment').' '.$account->receipt_no.' · '.($account->student?->name ?? '').' · '.$label));
        } else {
            BankLedger::remove($account);
        }
    }

    public function update($table_name, $table_value)
    {
        [$column_name, $table_id] = array_pad(explode('~', $table_name), 2, null);
        if ($table_value == 'z') {
            $table_value = null;
        }

        $account = Account::findOrFail($table_id);

        if ($column_name == 'paid' || $column_name == 'sent') {
            $account->update([$column_name => $table_value == 'yes' ? Carbon::now() : null]);

            return ['account' => $account, 'column_name' => 'tr~'.$table_id];
        }

        abort_unless(in_array($column_name, array_merge(self::AMOUNT_COLUMNS, ['remarks']), true), 422);

        $account->update([$column_name => $table_value]);
        $total = $this->sumAmounts($account);
        $account->update(['total' => $total]);

        return ['total' => $total, 'column_name' => 'total~'.$table_id];
    }

    private function createPrefilled(Student $student, AccountMonth $month): Account
    {
        $account = new Account(['student_id' => $student->id, 'account_month_id' => $month->id]);
        $account->fill($this->enrolmentValues($student, $month));
        $account->total = $this->sumAmounts($account) ?: null;
        $account->save();

        return $account;
    }

    /** Bill columns taken from the student's enrolment. */
    private function enrolmentValues(Student $student, AccountMonth $month): array
    {
        return BillRefresh::values($student, (int) $month->year, (int) $month->month);
    }

    private function sumAmounts(Account $account): float
    {
        return BillRefresh::total($account);
    }
}
