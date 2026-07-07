namespace App\Http\Controllers;

use App\Models\Expense;
use Illuminate\Http\Request;

class ExpenseController extends Controller {
    public function store(Request $request) {
        // រក្សាទុកទិន្នន័យការចំណាយចូលទៅក្នុងតារាង expenses
        Expense::create([
            'title' => $request->title,
            'category' => $request->category,
            'amount' => $request->amount,
            'expense_date' => now(), // កត់ត្រាថ្ងៃខែសព្វថ្ងៃដោយស្វ័យប្រវត្តិ
        ]);

        return redirect()->back()->with('success', 'បានកត់ត្រាការចំណាយដោយជោគជ័យ!');
    }
}