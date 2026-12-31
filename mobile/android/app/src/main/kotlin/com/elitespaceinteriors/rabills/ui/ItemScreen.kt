package com.elitespaceinteriors.rabills.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.Saver
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.hapticfeedback.HapticFeedbackType
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.platform.LocalHapticFeedback
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.elitespaceinteriors.rabills.*
import kotlinx.coroutines.launch
import java.util.UUID

private val lineSaver = Saver<Line?, String>({ it?.let { line -> json.encodeToString(Line.serializer(), line) } ?: "" },
    { if (it.isEmpty()) null else json.decodeFromString(Line.serializer(), it) })

@Composable fun ItemScreen(model: AppModel, billId: Long, itemId: Long, back: () -> Unit, openItem: (Long) -> Unit) {
    val version by model.changes.collectAsState()
    val bill = remember(version) { model.bill(billId) }
    val item = bill?.items?.firstOrNull { it.id == itemId }
    if (item == null) {
        Column { Bar("Item", "", back); Empty(Icons.Bill, "This item is not on your phone yet", "Go back and open the bill with a connection.") }
        return
    }
    val pending = remember(version) { model.pending(billId) }
    val lines = shownLines(item, pending)
    val waiting = pending.any { it.itemId == itemId }
    val position = bill.items.indexOf(item)
    var editing by rememberSaveable(stateSaver = lineSaver) { mutableStateOf(null) }
    val snackbar = remember { SnackbarHostState() }
    val scope = rememberCoroutineScope()
    val list = rememberLazyListState()

    fun newLine(location: String = "") = Line(UUID.randomUUID().toString(), location = location, count = if (item.mode == "count") "" else "1")
    fun delete(line: Line) {
        model.deleteLine(billId, itemId, line)
        scope.launch { if (snackbar.showSnackbar("Measurement deleted", "Undo", duration = SnackbarDuration.Long) == SnackbarResult.ActionPerformed) model.undoDelete(billId, itemId, line) }
    }

    Scaffold(containerColor = CanvasStone, contentWindowInsets = WindowInsets(0),
        topBar = { Bar("${item.number} · ${item.title}", "${bill.raNumber} · item ${position + 1} of ${bill.items.size}", back) },
        snackbarHost = { SnackbarHost(snackbar) },
        bottomBar = {
            val line = editing
            if (line != null) EntryPanel(item, line, isNew = lines.none { it.line.uuid == line.uuid }, change = { editing = it }, close = { editing = null }, save = { another ->
                model.saveLine(billId, itemId, line)
                editing = if (another) newLine(line.location.trim()) else null
                if (another) scope.launch { list.animateScrollToItem(Int.MAX_VALUE.coerceAtMost(list.layoutInfo.totalItemsCount)) }
            }) else Surface(color = Color.White, shadowElevation = 8.dp) {
                Row(Modifier.navigationBarsPadding().padding(12.dp), horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
                    StepButton(Icons.Previous, "Previous item", bill.items.getOrNull(position - 1)?.id, openItem)
                    if (bill.can.edit) BigButton("Add measurement", Modifier.weight(1f)) { editing = newLine(lines.lastOrNull()?.line?.location.orEmpty()) }
                    else Text("Read only", Modifier.weight(1f), color = Muted, textAlign = androidx.compose.ui.text.style.TextAlign.Center)
                    StepButton(Icons.Next, "Next item", bill.items.getOrNull(position + 1)?.id, openItem)
                }
            }
        }) { padding ->
        LazyColumn(Modifier.padding(padding).fillMaxSize(), list, contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            item { ClaimPanel(item, waiting) }
            if (item.earlier.isNotEmpty()) item { EarlierPanel(item) }
            if (lines.isEmpty()) item { Empty(Icons.Add, "Nothing measured yet", if (bill.can.edit) "Add a line for each room, wall or area." else "This bill has no lines for this item.") }
            itemsIndexed(lines, { _, shown -> shown.line.uuid }) { index, shown ->
                LineCard(index + 1, item, shown, selected = editing?.uuid == shown.line.uuid, editable = bill.can.edit,
                    edit = { editing = shown.line }, delete = { editing = null; delete(shown.line) }, model = model)
            }
        }
    }
}

@Composable private fun StepButton(icon: androidx.compose.ui.graphics.vector.ImageVector, label: String, target: Long?, open: (Long) -> Unit) =
    FilledTonalIconButton({ target?.let(open) }, Modifier.size(52.dp), enabled = target != null) { Icon(icon, label) }

@Composable private fun ClaimPanel(item: Item, waiting: Boolean) = Panel {
    var full by rememberSaveable { mutableStateOf(false) }
    if (waiting) Text("Updates after sending", color = Warning, style = MaterialTheme.typography.labelLarge, modifier = Modifier.padding(bottom = 8.dp))
    Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        Figure("This claim", item.claim, Modifier.weight(1f), strong = true); Figure("Amount", item.amount, Modifier.weight(1f), strong = true)
    }
    Row(Modifier.padding(top = 12.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        Figure("PO limit", item.limit, Modifier.weight(1f)); Figure("Claimed earlier", item.previous, Modifier.weight(1f)); Figure("Measured", item.measured, Modifier.weight(1f))
    }
    if (item.overLimit) Text("${item.pending} is above the PO limit and stays out of the claim until a PO amendment.", Modifier.padding(top = 12.dp), color = Warning)
    if (item.correction) Text("This claim is negative because it corrects an earlier bill.", Modifier.padding(top = 12.dp), color = Warning)
    if (item.description.isNotBlank()) {
        if (full) Text(item.description, Modifier.padding(top = 12.dp), color = Muted)
        TextButton({ full = !full }, Modifier.heightIn(min = 48.dp), contentPadding = PaddingValues(0.dp)) { Text(if (full) "Hide specification" else "Show specification") }
    }
}

@Composable private fun EarlierPanel(item: Item) = Panel {
    var open by rememberSaveable { mutableStateOf(false) }
    Row(Modifier.fillMaxWidth().heightIn(min = 48.dp).clickable(role = Role.Button) { open = !open }, verticalAlignment = Alignment.CenterVertically) {
        Text("Earlier bills", Modifier.weight(1f), style = MaterialTheme.typography.titleMedium)
        Text(if (open) "Hide" else "Show", color = Burgundy)
    }
    if (open) item.earlier.forEach { old ->
        Text("RA${old.sequence} · claimed ${old.claim}", Modifier.padding(top = 8.dp), fontWeight = FontWeight.SemiBold)
        old.lines.forEach { Text("${it.location.ifBlank { "No location" }}: ${dimensions(it, item.mode)} = ${it.quantity}", color = Muted, style = MaterialTheme.typography.bodyMedium.merge(Figures)) }
    }
}

fun dimensions(line: Line, mode: String): String = fieldsFor(mode).drop(1).mapNotNull { field ->
    line.value(field).takeIf { it.isNotBlank() }?.let { if (field == Field.Count) it else "$it m" + if (field == Field.Length) "" else " ${field.label.first()}" }
}.joinToString(" × ")

@Composable private fun LineCard(number: Int, item: Item, shown: ShownLine, selected: Boolean, editable: Boolean, edit: () -> Unit, delete: () -> Unit, model: AppModel) {
    val line = shown.line
    Panel(Modifier.clip(MaterialTheme.shapes.large).border(if (selected) 2.dp else 0.dp, if (selected) Burgundy else Color.Transparent, MaterialTheme.shapes.large).clickable(editable, "Edit measurement", onClick = edit)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text("$number. ${line.location.ifBlank { "No location" }}", style = MaterialTheme.typography.titleMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(dimensions(line, item.mode), color = Muted, style = MaterialTheme.typography.bodyMedium.merge(Figures))
                if (shown.state == SendState.Saved) Text(line.quantity, style = MaterialTheme.typography.titleMedium.merge(Figures))
                Spacer(Modifier.height(4.dp))
                when (shown.state) {
                    SendState.Saved -> Badge("Saved", Success, SuccessTint)
                    SendState.Waiting -> Badge("Waiting to send", Warning, WarningTint)
                    SendState.Attention -> Badge("Needs attention", Warning, WarningTint)
                }
            }
            if (editable) IconButton(delete, Modifier.size(48.dp)) { Icon(Icons.Delete, "Delete measurement $number", tint = Muted) }
        }
        val change = shown.pending
        if (change?.problem != null) Column(Modifier.padding(top = 12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(change.problem, color = Warning)
            if (change.conflict) {
                Text(if (change.delete) "You deleted this line." else "Yours: ${dimensions(change.line, item.mode)}")
                Text(change.theirs?.let { "Theirs: ${it.location.ifBlank { "No location" }}, ${dimensions(it, item.mode)}" } ?: "Theirs: deleted")
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    QuietButton(if (change.delete) "Delete it" else "Keep mine", Modifier.weight(1f)) { model.keepMine(change) }
                    QuietButton("Keep theirs", Modifier.weight(1f)) { model.keepTheirs(change) }
                }
            } else Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                QuietButton("Try again", Modifier.weight(1f)) { model.retry(change) }
                QuietButton("Discard", Modifier.weight(1f)) { model.keepTheirs(change) }
            }
        }
    }
}

/** One-handed entry: boxes on top, a large number pad below, and Next moving through the boxes. */
@Composable private fun EntryPanel(item: Item, line: Line, isNew: Boolean, change: (Line) -> Unit, close: () -> Unit, save: (Boolean) -> Unit) {
    val fields = fieldsFor(item.mode)
    // Location is usually the same as the line before, so start at the first number once there is one.
    var field by rememberSaveable(line.uuid) { mutableStateOf(if (line.location.isBlank()) Field.Location else if (item.mode == "count") Field.Count else if (isNew) Field.Length else Field.Count) }
    var replace by rememberSaveable(line.uuid, field) { mutableStateOf(true) }
    val haptic = LocalHapticFeedback.current
    val focus = LocalFocusManager.current
    val locationFocus = remember { FocusRequester() }
    BackHandler(onBack = close)
    LaunchedEffect(line.uuid, field) { if (field == Field.Location) locationFocus.requestFocus() else focus.clearFocus() }
    val last = field == fields.last()
    val next = { if (last) save(true) else field = fields[fields.indexOf(field) + 1] }
    val ready = fields.drop(1).any { line.value(it).any(Char::isDigit) }

    Surface(color = Color.White, shadowElevation = 16.dp) {
        Column(Modifier.imePadding().navigationBarsPadding().padding(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                OutlinedTextField(line.location, { if (it.length <= 240) change(line.copy(location = it)) }, Modifier.weight(1f).focusRequester(locationFocus).onFocus { field = Field.Location },
                    label = { Text("Location") }, placeholder = { Text("e.g. Reception, north wall") }, singleLine = true,
                    keyboardOptions = KeyboardOptions(KeyboardCapitalization.Sentences, imeAction = ImeAction.Next), keyboardActions = KeyboardActions(onNext = { next() }))
                IconButton(close, Modifier.size(48.dp)) { Icon(Icons.Close, "Close without saving") }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                fields.drop(1).forEach { f -> NumberBox(f, line.value(f), f == field, Modifier.weight(1f)) { field = f; replace = true } }
            }
            if (item.mode == "area" && line.width.any { it in '1'..'9' } && line.height.any { it in '1'..'9' }) Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                Text("Area uses", color = Muted)
                FilterChip(line.basis != "width", { change(line.copy(basis = "height")) }, { Text("Length × Height") })
                FilterChip(line.basis == "width", { change(line.copy(basis = "width")) }, { Text("Length × Width") })
            }
            if (field != Field.Location) {
                val press = { key: Char -> haptic.performHapticFeedback(HapticFeedbackType.KeyboardTap); change(line.with(field, typeKey(line.value(field), key, field, replace))); if (key != '-') replace = false }
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    Column(Modifier.weight(3f), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        listOf("123", "456", "789").forEach { row -> Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { row.forEach { Key("$it", Modifier.weight(1f)) { press(it) } } } }
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            Key("−", Modifier.weight(1f), "Minus, for a deduction", field == Field.Count) { press('-') }
                            Key("0", Modifier.weight(1f)) { press('0') }
                            Key(".", Modifier.weight(1f), "Decimal point") { press('.') }
                        }
                    }
                    Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Surface({ press('<') }, Modifier.fillMaxWidth().height(54.dp), shape = MaterialTheme.shapes.small, color = Subtle) { Box(contentAlignment = Alignment.Center) { Icon(Icons.Backspace, "Delete last digit") } }
                        Button({ if (!last) next() }, Modifier.fillMaxWidth().height(174.dp), enabled = !last, shape = MaterialTheme.shapes.small, contentPadding = PaddingValues(4.dp)) { Text("Next") }
                    }
                }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                QuietButton("Save", Modifier.weight(1f), ready) { save(false) }
                if (isNew) BigButton("Save and add another", Modifier.weight(1.6f), ready) { save(true) }
            }
        }
    }
}

private fun Modifier.onFocus(action: () -> Unit) = onFocusChanged { if (it.isFocused) action() }

@Composable private fun NumberBox(field: Field, value: String, active: Boolean, modifier: Modifier, select: () -> Unit) =
    Column(modifier.heightIn(min = 56.dp).clip(MaterialTheme.shapes.small).background(if (active) Tint else Subtle).border(if (active) 2.dp else 1.dp, if (active) Burgundy else Hairline, MaterialTheme.shapes.small)
        .clickable(role = Role.Button, onClick = select).padding(horizontal = 8.dp, vertical = 6.dp).semantics(mergeDescendants = true) { contentDescription = "${field.label} ${field.hint}, ${value.ifEmpty { "empty" }}" }) {
        Text(field.label + if (field.hint.isEmpty()) "" else " ${field.hint}", color = Muted, style = MaterialTheme.typography.labelSmall, maxLines = 1)
        Text(value.ifEmpty { "–" }, style = MaterialTheme.typography.titleMedium.merge(Figures), maxLines = 1, overflow = TextOverflow.StartEllipsis)
    }

@Composable private fun Key(label: String, modifier: Modifier, description: String = label, enabled: Boolean = true, press: () -> Unit) =
    Surface(press, modifier.height(54.dp).semantics { contentDescription = description }, enabled, MaterialTheme.shapes.small, Subtle, if (enabled) Ink else Muted.copy(alpha = .4f)) {
        Box(contentAlignment = Alignment.Center) { Text(label, style = MaterialTheme.typography.titleLarge) }
    }
