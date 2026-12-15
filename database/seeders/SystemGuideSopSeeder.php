<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\SopRecord;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * "How to use the system" guides in the SOP Library, one per module, assigned to the roles that use it.
 *
 * They describe this system's own screens and rules (taken from the code: config/permissions.php, the
 * forms and their validation). They are not restaurant policies: business procedures such as receiving
 * deliveries or food safety stay in the owner's SOPs (SOP-01 to SOP-06).
 *
 * Safe to run more than once: a guide whose code already exists is left alone, so edits made by
 * Management in the SOP Library are never overwritten.
 *
 *   php artisan db:seed --class=SystemGuideSopSeeder
 */
class SystemGuideSopSeeder extends Seeder
{
    private const ALL = ['admin', 'branch_manager', 'commissary_staff', 'branch_staff'];

    public function run(): void
    {
        $author = User::where('username', 'admin')->first() ?? User::orderBy('id')->firstOrFail();
        $roleIds = Role::pluck('id', 'slug');

        foreach ($this->guides() as $guide) {
            if (SopRecord::where('sop_code', $guide['code'])->exists()) {
                continue;
            }

            $sop = SopRecord::create([
                'sop_code' => $guide['code'],
                'title' => $guide['title'],
                'category' => $guide['category'],
                'description' => $guide['description'],
                'content' => trim($guide['content']),
                'version_no' => 1,
                'effective_date' => null,
                'status' => SopRecord::STATUS_ACTIVE,
                'created_by' => $author->id,
            ]);
            $sop->roles()->sync($roleIds->only($guide['roles'])->values());
        }
    }

    /** @return array<int, array{code: string, title: string, category: string, description: string, roles: array<int, string>, content: string}> */
    private function guides(): array
    {
        return [
            [
                'code' => 'GUIDE-01',
                'title' => 'Getting started: logging in and finding your way',
                'category' => 'System Guide',
                'description' => 'Log in, use the menu, search, alerts, dark mode and your profile.',
                'roles' => self::ALL,
                'content' => <<<'MD'
## Logging in
1. Open the system and enter the **username** and **password** given to you by Management.
2. Click **Log in**. Tick **Remember me** only on your own device.
3. Forgot your password? Ask Management (admin) to set a new one.

## Finding your way
- The **menu on the left** only shows the pages your role is allowed to use.
- The top bar shows where you are (for example *Stella's Cuisine › Inventory › Stock Levels*).
- **Search** (top bar, or press **Ctrl + K**): type at least 2 letters to find items, products, transfers, SOPs and employees you are allowed to see.
- **Alerts** (yellow button): things waiting for you, such as low stock, transfers to receive or release, and unfinished stock counts. Click one to open it.
- The **moon/sun** button switches between dark and light mode.

## Your account
1. Click your name (top right) › **Profile**.
2. You can update your details and **change your password** (use at least 8 characters, and do not share it).
3. Click your name › **Log Out** when you finish, especially on a shared computer.

## Good to know
- Managers and staff only see **their own location**. Management sees all locations.
- Everything you save is recorded with **your name and the time**.
MD,
            ],
            [
                'code' => 'GUIDE-02',
                'title' => 'Checking stock levels and low stock',
                'category' => 'Inventory',
                'description' => 'See what is on hand at each location and which items are low.',
                'roles' => self::ALL,
                'content' => <<<'MD'
## Open the page
Menu: **Inventory › Stock Levels**.

## Read the table
- Each row is an item. Each location shows its **quantity on hand** and its **reorder level**.
- Management and commissary staff can choose **All locations** to compare every location side by side. Managers and staff see their own location.

## Find what you need
1. **Search** by item name or code, or filter by **Category** and **Type**.
2. To see only items that need restocking, choose **one location** first, then tick **Show low stock only**.
3. Click **Filter**. Click **×** to clear the filters.

## Good to know
- An item is **low** when its quantity is at or below the reorder level for that location.
- Stock changes only through transactions, transfers, production and stock counts, so the number here is always the result of recorded movements.
MD,
            ],
            [
                'code' => 'GUIDE-03',
                'title' => 'Recording a stock transaction (received, issued, damaged)',
                'category' => 'Inventory',
                'description' => 'Record stock coming in, going out, or spoiled at your location.',
                'roles' => self::ALL,
                'content' => <<<'MD'
## When to use it
- **Received**: stock arrived (for example a supplier delivery). Adds stock.
- **Issued**: stock taken out for use. Deducts stock.
- **Damaged / Spoiled**: stock that can no longer be used. Deducts stock.

Stock transfers and production are **not** recorded here; they have their own pages.

## Steps
1. Menu: **Inventory › Record Transaction**.
2. Choose the **Type**.
3. Choose the **Location** (managers and staff can only choose their own).
4. Choose the **Item**. Type part of the name or code to filter the list.
5. Enter the **Quantity** in the unit shown next to the box.
6. Check the **Date and Time**.
7. Add **Remarks** if helpful, such as the supplier, receipt number, or reason for damage.
8. Click **Save Transaction**.

## Rules
- You **cannot issue more than the stock on hand**.
- Saved transactions **cannot be edited or deleted**; they are the audit trail. A mistake is corrected during the next stock count.
MD,
            ],
            [
                'code' => 'GUIDE-04',
                'title' => 'Tracing stock movements in Transaction History',
                'category' => 'Inventory',
                'description' => 'Find who moved stock, when, where and why.',
                'roles' => self::ALL,
                'content' => <<<'MD'
## Open the page
Menu: **Inventory › Transaction History**.

## What each row shows
Date and time, item, location, **type** (Received, Issued, Damaged / Spoiled, Transfer In/Out, Used in Production, Production Output, Count Adjustment), quantity, remarks, and **who recorded it**.

## Tracing a difference
1. Filter by **Location**, **Item** (name or code) and **Type**, then click **Filter**.
2. Look for the movement that explains the difference, for example a missing *Received* or an extra *Issued*.
3. Open the related transfer, production record or stock count from its reference when one is shown.
4. Report what you find to your manager.

## Good to know
- Managers and staff see their own location; Management sees all locations.
- History cannot be changed, so it can always be used to check what happened.
MD,
            ],
            [
                'code' => 'GUIDE-05',
                'title' => 'Doing a stock count (blind count)',
                'category' => 'Inventory',
                'description' => 'Count stock at your location; the system corrects differences.',
                'roles' => ['branch_manager', 'commissary_staff', 'branch_staff'],
                'content' => <<<'MD'
## Start the count
1. Menu: **Inventory › Stock Counts** › **Start Stock Count**.
2. Check the **Location** and **Count Date**.
3. Under **What will you count?**, choose **whole categories**, **specific items**, or both (up to 300 items per count).
4. Add **Remarks** if useful (for example *Closing count*), then click **Start Count**.

## Count and enter
1. Physically count each item.
2. Enter the **Counted Quantity** in the unit shown. Enter **0** if there is none.
3. This is a **blind count**: the system does not show its own number, so count what is really there.
4. Click **Save Progress** to continue later. An unfinished count shows **In progress** with a **Continue** button.

## Complete it
1. When every item is entered, click **Complete Count** and confirm.
2. The system compares your numbers with its records and **corrects the stock** to what you counted.
3. Differences are listed as **discrepancies** (Variance = Counted − System; negative means stock was missing).

## Good to know
- Completing a count **cannot be undone**. A draft can be deleted without changing stock.
- A location's **first count sets its opening stock**.
MD,
            ],
            [
                'code' => 'GUIDE-06',
                'title' => 'Preparing and releasing a stock transfer (commissary)',
                'category' => 'Stock Transfers',
                'description' => 'Send stock from the commissary to a branch.',
                'roles' => ['commissary_staff'],
                'content' => <<<'MD'
## 1. Prepare the transfer
1. Menu: **Inventory › Stock Transfers** › **New Transfer**.
2. **From** is the commissary. Choose the branch in **To (Branch)** and the **Transfer Date**.
3. Add each item: choose it (commissary stock is shown in brackets), enter the **Quantity**, click **Add**. Up to 100 items.
4. Add **Remarks** if needed and save. The transfer is now **Pending**; no stock has moved yet.
5. While pending, you can still **Edit** it.

## 2. Release it
1. When the items leave the commissary, open the transfer and click **Release**.
2. The quantities are **deducted from commissary stock** now. Release is blocked if an item does not have enough stock.
3. Click **Print Slip** to send a printed copy with the delivery.

## Cancelling
- **Cancel Transfer** is allowed until the branch receives it.
- A **pending** transfer is cancelled without moving stock (reason optional).
- A **released** transfer needs a **reason**; the stock is returned to the commissary.
MD,
            ],
            [
                'code' => 'GUIDE-07',
                'title' => 'Receiving a stock transfer at the branch',
                'category' => 'Stock Transfers',
                'description' => 'Confirm what arrived from the commissary.',
                'roles' => ['branch_manager', 'branch_staff'],
                'content' => <<<'MD'
## Steps
1. Menu: **Inventory › Stock Transfers**, or click the **Alerts** button when a transfer is waiting.
2. Open the **Released (in transit)** transfer for your branch.
3. Count what actually arrived. For each item enter the **Received** quantity (0 if nothing arrived).
4. If received is **less than sent**, write the **Reason if different** (for example *2 trays spoiled*).
5. Click **Confirm Receipt** and confirm.

## Rules
- Received **cannot be more than sent**. Note any extra items in the remarks.
- Confirming **adds the received quantities to your branch stock** and **cannot be undone**.
- Short deliveries are recorded as **transfer discrepancies** and appear in the reports.
MD,
            ],
            [
                'code' => 'GUIDE-08',
                'title' => 'Recording food production (commissary)',
                'category' => 'Production',
                'description' => 'Record a batch made and the ingredients used.',
                'roles' => ['commissary_staff'],
                'content' => <<<'MD'
## Steps
1. Menu: **Production › Record Production**.
2. Choose the **Product Made**.
3. Enter the **Quantity Made** as a **whole number** in the product's unit (serving, order, pack, slice, bilao, tray).
4. Check the **Production Date** (it cannot be in the future).
5. Under **Ingredients Used**, add what was **actually used** for this batch: choose the ingredient (commissary stock in brackets), enter the **Quantity Used**, click **Add**. Ingredient amounts may have decimals (for example 2.5 kg).
6. Add **Remarks** if needed and click **Save Production**.

## What the system does
- **Deducts the ingredients** from commissary stock and **adds the finished product**, in one step.
- If any ingredient does not have enough stock, **nothing is saved**.

## Good to know
- Saved production records are kept as history and can be viewed in **Production › Production History**.
MD,
            ],
            [
                'code' => 'GUIDE-09',
                'title' => 'Using Production Planning and Production History',
                'category' => 'Production',
                'description' => 'Decide how much to produce using remaining stock and expected sales.',
                'roles' => ['admin', 'branch_manager', 'commissary_staff'],
                'content' => <<<'MD'
## Production Planning
Menu: **Production › Planning**.
- Shows each product's **remaining stock** at each location, what was produced recently, and **Expected Sales** from the latest sales forecast.
- Compare **what is left** with **what is expected to sell** to decide how much to make.
- For accurate leftovers, complete the **closing stock count** at each location first.
- Quantities are shown as whole units. Expected Sales is a guide, not a guarantee.
- Branch managers see their own branch.

## Production History
Menu: **Production › Production History**.
1. Filter by **Product** and date (**From** / **To**), then click **Filter**.
2. Click **View** to see a batch's ingredients, quantities and who recorded it.
MD,
            ],
            [
                'code' => 'GUIDE-10',
                'title' => 'Importing POS sales and linking unmatched products',
                'category' => 'Sales',
                'description' => 'Bring in sales exported from the POS (the POS itself is not touched).',
                'roles' => ['admin'],
                'content' => <<<'MD'
## Before you start
- Export the sales from the existing POS as a file. This system **only reads exported files**; it never connects to or changes the POS.
- Save it as **CSV** (in Excel: File › Save As › *CSV UTF-8*). Maximum 5 MB.
- The first row must have the column headers shown on the import page. Click **Download Empty Template** to get the exact format.

## Import
1. Menu: **Sales › POS Sales Imports** › **Import Sales**.
2. Choose the **Location** whose POS the file came from.
3. Choose the **CSV File** and import.
4. If problems are found, **nothing is imported**; the rows and problems are listed. Fix them and upload the whole file again.

## Link unmatched products
1. Open **Unmatched Products** from the imports page.
2. For each POS name that did not match, choose the right product and click **Link**.
3. Linked sales are then used by Sales Analysis.

## Good to know
- Refunds and voids are not imported.
- An import can be deleted only until an analysis has used it.
MD,
            ],
            [
                'code' => 'GUIDE-11',
                'title' => 'Running sales analysis and the sales forecast',
                'category' => 'Sales',
                'description' => 'Find best and slow sellers and forecast the next 7 days.',
                'roles' => ['admin'],
                'content' => <<<'MD'
## Product Performance (profit, frequency, k-means groups)
1. Menu: **Sales › Sales Analysis**.
2. Under **Product Performance**, choose the period (**From** / **To**) and a **Location** or *All locations*.
3. Click **Run Product Analysis**.
4. The result shows each product's net sales, cost, gross profit, margin and **receipts** (how often it is bought), and groups products into **High / Medium / Low performers**.
5. Click a column header to **sort** the table; use the page links for more products.

## Sales Forecast (regression)
1. Under **Sales Forecast**, choose the period to **Learn from** and click **Run Forecast**.
2. The forecast shows the next **7 days** per product and location. **R²** (0 to 1) shows how well the model fits past sales; closer to 1 is better.
3. Expected Sales on **Production Planning** comes from the latest forecast.

## Good to know
- Every run is **saved** under **Saved Runs**, so its results stay the same even if costs change later.
- Products without a **unit cost** have no profit and are not grouped; set the cost on the linked item, then run again.
MD,
            ],
            [
                'code' => 'GUIDE-12',
                'title' => 'Viewing the Dashboard and Reports',
                'category' => 'Reports',
                'description' => 'Key figures and printable reports for your scope.',
                'roles' => ['admin', 'branch_manager'],
                'content' => <<<'MD'
## Dashboard
- Opens after you log in. Choose the period (**7, 30 or 90 days**).
- Management sees all locations, including sales in pesos. Branch managers see their own branch, without peso values.

## Reports
Menu: **Reports › Reports**.
1. Choose a report:
   - **Inventory Movement**: opening, in, out and closing per item.
   - **Stock Discrepancies**: differences from stock counts and short deliveries.
   - **Transfers by Branch**: transfers sent, shortages and delivery time.
   - **Production**: quantities produced, ingredients used and daily output.
   - **Product Profitability** and **Sales Frequency** (Management only): from a saved sales analysis.
2. Set the period and filters, then view it.
3. Use **Print** (or save as PDF) or download **CSV** for Excel.

## Good to know
- Branch managers' reports cover their own branch only.
MD,
            ],
            [
                'code' => 'GUIDE-13',
                'title' => 'Managing items, categories and products',
                'category' => 'Administration',
                'description' => 'Keep the item list, costs, reorder levels and sellable products up to date.',
                'roles' => ['admin'],
                'content' => <<<'MD'
## Items (Inventory › Items)
1. Click **Add Item**.
2. Enter a unique **Item Code** (letters, numbers, dots, dashes), **Item Name**, **Category**, **Type** (Ingredient, In Preparation, or Finished Product) and **Unit** (for example kg, pcs, bilao).
3. Enter the **Unit Cost (₱)** (used for profitability) and the **Default Reorder Level** (low-stock warning). Each location can have its own level on the item's page.
4. Save. Items are never deleted; mark them **Inactive** instead.

## Import many items (Inventory › Items › Import CSV)
1. Click **Download Empty Template** and fill it in. Categories must already exist.
2. Upload the CSV. If any row has an error, **nothing is imported**; fix the listed rows and upload again.
3. Stock quantities are not imported; opening stock comes from the first stock count.

## Categories (Catalog › Categories)
Add or rename categories used to group items.

## Products (Catalog › Products)
1. Click **Add Product**. Use the same **Product Name** as in the POS if possible; the **POS Product Code** is optional.
2. Link it to a **Finished Product** inventory item. Production adds stock to that item, and its unit cost is the product cost.
3. Enter the **Selling Price (₱)** and save.
MD,
            ],
            [
                'code' => 'GUIDE-14',
                'title' => 'Managing employees, roles and locations',
                'category' => 'Administration',
                'description' => 'Create accounts, assign roles and locations, and deactivate leavers.',
                'roles' => ['admin'],
                'content' => <<<'MD'
## Add an employee (Administration › Employees)
1. Click **Add Employee**.
2. Enter the **First Name** and **Last Name** (email and contact number are optional).
3. Choose a **Username** (lowercase letters, numbers, dots, underscores, dashes) and an **Initial Password** of at least 8 characters. Give it to the employee privately.
4. Choose the **Role(s)** and the **Assigned Location**:
   - Branch Manager and Branch Staff: their **branch**.
   - Commissary Staff: the **commissary**.
   - Management: no location (oversees all).
5. Save.

## When someone leaves or forgets a password
- Open the employee › **Edit**: use **Reset Password** to set a new one, or **Deactivate Account** so it can no longer log in. Their past records stay.

## Roles (Administration › Roles)
- Shows each role and its responsibilities. You can edit the name, description and responsibilities. What each role is allowed to do is fixed by the system.

## Locations (Administration › Locations)
- Add or edit the commissary and branches. A location can be marked inactive instead of deleted.
MD,
            ],
            [
                'code' => 'GUIDE-15',
                'title' => 'Writing and publishing SOPs',
                'category' => 'Administration',
                'description' => 'Add procedures to the SOP Library and choose who sees them.',
                'roles' => ['admin'],
                'content' => <<<'MD'
## Add an SOP (Procedures › SOP Library)
1. Click **New SOP**.
2. Enter a unique **SOP Code** (no spaces), the **Title**, a **Category** (pick one or type a new one) and an optional **Short Description**.
3. Write the **Procedure**. Use **Preview** to check it. Formatting: `##` for a heading, `1.` for numbered steps, `-` for bullets, `**bold**`.
4. Under **Who should follow this procedure?**, tick the roles.
5. Optional: set an **Effective Date**; staff see it from that date.
6. **Save as Draft** (only Management sees it) or **Active** (staff with the chosen roles see it).

## Updating an SOP
- Editing the procedure creates a **new version**; older versions are kept under **Versions**.
- Use **Print** to give a paper copy.
- Change the status to **Archived** (under **Manage** on the SOP page) when it is no longer used, instead of deleting it.
MD,
            ],
            [
                'code' => 'GUIDE-16',
                'title' => 'Using the SOP Library',
                'category' => 'System Guide',
                'description' => 'Find and follow the procedures assigned to your role.',
                'roles' => self::ALL,
                'content' => <<<'MD'
## Find a procedure
1. Menu: **Procedures › SOP Library**.
2. You see the **active** procedures assigned to your role.
3. **Search** by code or title, or filter by **Category**.

## Follow it
1. Open the SOP and read the steps before doing the task.
2. Use **Print** if you need a paper copy at your station.
3. If a step is unclear or no longer matches how the work is done, tell your manager so Management can update it.

## Good to know
- Guides that start with **GUIDE-** explain how to use this system. Other SOPs are the restaurant's own work procedures.
MD,
            ],
        ];
    }
}
