<?php

namespace App\Http\Controllers;

use App\Models\Food;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Food purchases: date, what was bought and how much it cost. */
class FoodController extends Controller
{
    /** Food was the lunch spending: it is now recorded on the Lunch page (and as Lunch expenses). */
    public function index(Request $request)
    {
        return redirect()->route('lunch.index')->with('success', __('Food is now recorded under Lunch.'));
    }

    public function create()
    {
        return redirect()->route('lunch.index');
    }

    public function store(Request $request)
    {
        Food::create($this->validated($request));

        return redirect()->route('food.index')->with('success', __('Food saved.'));
    }

    public function edit(Food $food)
    {
        return view('food.create')->with('food', $food);
    }

    public function update(Request $request, Food $food)
    {
        $food->update($this->validated($request));

        return redirect()->route('food.index')->with('success', __('Food saved.'));
    }

    public function destroy(Food $food)
    {
        $food->delete();

        return redirect()->route('food.index');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'date_of_food' => ['required', 'date'],
            'item' => ['required', 'string', 'max:255'],
            'total' => ['required', 'numeric', 'min:0'],
        ]);
        $date = Carbon::parse($data['date_of_food']);

        return $data + ['month' => $date->format('m'), 'year' => $date->format('Y')];
    }
}
