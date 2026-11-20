<?php

/*
| Warehouse cells (Spec 06 section 33): cell list, cell page, cell moves and cell labels.
*/

return [

    'title' => 'Cells',
    'intro' => 'Cells are the storage places inside a warehouse. 1C keeps the stock totals; here you record in which cell the goods lie.',
    'cell' => 'Cell',
    'search_placeholder' => 'Search by cell code',
    'empty' => 'No cells here yet.',

    'fields' => [
        'code' => 'Code',
        'note' => 'Note',
        'serial_units' => 'Units with serial numbers',
        'other_items' => 'Items without serial numbers',
        'on_hand' => 'On hand',
        'in_cells' => 'In cells',
        'difference' => 'Difference',
        'when' => 'When',
        'who' => 'Who',
        'from_to' => 'From → to',
        'reason' => 'What happened',
    ],

    'status' => [
        'on' => 'On',
        'off' => 'Off',
    ],

    'add' => [
        'button' => 'Add cells',
        'label' => 'Cell codes',
        'hint' => 'One code per line; commas and semicolons also separate codes. Latin letters, digits and . _ / - are allowed, up to :max characters.',
        'submit' => 'Add',
        'created' => 'Cells added: :count',
        'existing' => 'Already exist:',
        'invalid' => 'Wrong code, not added:',
    ],

    'actions' => [
        'print_labels' => 'Print cell labels',
        'print_label' => 'Print label',
        'edit_note' => 'Edit note',
        'switch_off' => 'Switch off',
        'switch_on' => 'Switch on',
    ],

    'flash' => [
        'note_saved' => 'Note saved.',
        'switched_on' => 'Cell :cell is switched on.',
        'switched_off' => 'Cell :cell is switched off.',
    ],

    'errors' => [
        'no_warehouse' => 'There is no active warehouse.',
        'not_empty' => 'Cell :cell still holds goods. Move them out first, then switch the cell off.',
    ],

    'unplaced' => [
        'title' => 'Not placed',
        'hint' => 'Goods of this warehouse that have no cell yet. Difference = on hand minus in cells; a negative difference means more is in cells than 1C reports.',
        'empty' => 'Everything is in cells.',
        'more' => 'The first :shown of :total items are shown.',
    ],

    'show' => [
        'title' => 'Cell :cell',
        'back' => 'All cells',
        'serials' => 'Units with serial numbers',
        'serials_empty' => 'No units with serial numbers in this cell.',
        'quantities' => 'Items without serial numbers',
        'quantities_empty' => 'No other items in this cell.',
        'movements' => 'Changes',
        'movements_hint' => 'The last :count changes of this cell.',
        'movements_empty' => 'No changes yet.',
    ],

    'reasons' => [
        'placed' => 'Placed',
        'moved' => 'Moved',
        'picked' => 'Picked',
        'removed' => 'Removed',
    ],

    'move' => [
        'title' => 'Cell moves',
        'intro' => 'Scan a cell, then scan the serial numbers of the units you put into it. Nothing is sent to 1C.',
        'scan_label' => 'Scan a cell or a serial number',
        'scan_hint' => 'A cell code chooses the cell. Any other code is a serial number and goes into the chosen cell. Press Enter after typing.',
        'current_cell' => 'Goods go into cell',
        'no_cell' => 'No cell chosen. Scan a cell first.',
        'cell_off' => 'Cell :cell is switched off.',
        'cell_unknown' => 'Cell :code is not found in this warehouse.',
        'not_found' => 'Not a cell and not a serial number in stock in this warehouse.',
        'need_cell' => 'Scan a cell first.',
        'need_item' => 'Choose an item first.',
        'choose' => 'Several items have serial number :serial. Choose the item:',
        'log' => 'Scanned now',
        'log_empty' => 'Nothing scanned yet.',
        'ok' => 'Done',
        'error' => 'Error',
        'placed' => 'Put into :cell',
        'moved' => 'Moved from :from to :cell',
        'already' => 'Already in :cell',
        'quantity_title' => 'Items without serial numbers',
        'quantity_hint' => 'Choose an item and a quantity. Without a source cell the quantity is put away from the receiving area; with a source cell it is moved from that cell.',
        'lies_in' => 'Lies in:',
        'lies_nowhere' => 'not in any cell yet',
        'change_item' => 'Change item',
        'item_placeholder' => 'Name, SKU, article or barcode',
        'item_none' => 'No such item without serial numbers.',
        'source_cell' => 'From cell (optional)',
        'source_hint' => 'Leave empty to put away from the receiving area.',
        'put' => 'Put into cell',
        'take' => 'Take out of cell',
        'put_done' => ':item is put into cell :cell.',
        'moved_done' => ':item is moved from :from to :cell.',
        'taken_done' => ':item is taken out of cell :cell.',
    ],

    'labels' => [
        'title' => 'Cell labels',
        'count' => 'Labels: :count',
        'hint' => 'In the print window choose the label printer, paper size :width × :height mm, margins "None" and scale 100%.',
        'empty' => 'No cells to print.',
    ],

];
