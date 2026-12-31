package com.elitespaceinteriors.rabills.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.elitespaceinteriors.rabills.*

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun BillScreen(model: AppModel, id: Long, back: () -> Unit, openItem: (Long) -> Unit, openPrepared: () -> Unit) {
    val version by model.changes.collectAsState()
    val bill = remember(version) { model.bill(id) }
    val pending = remember(version) { model.pending(id) }
    var loading by remember { mutableStateOf(true) }
    var search by rememberSaveable { mutableStateOf("") }
    var submitting by rememberSaveable { mutableStateOf(false) }
    val refresh = { loading = true; model.refreshBill(id) { loading = false }; Unit }
    LaunchedEffect(id) { refresh() }

    Scaffold(containerColor = CanvasStone, contentWindowInsets = WindowInsets(0),
        topBar = { Bar(bill?.raNumber ?: "RA bill", bill?.let { "${it.client} · ${it.poNumber}" }.orEmpty(), back) },
        bottomBar = {
            if (bill != null) Surface(color = Color.White, shadowElevation = 8.dp) {
                Row(Modifier.navigationBarsPadding().padding(12.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    QuietButton("Prepared bill", Modifier.weight(1f), onClick = openPrepared)
                    if (bill.can.submit) BigButton("Submit", Modifier.weight(1f), enabled = pending.isEmpty()) { submitting = true }
                }
            }
        }) { padding ->
        PullToRefreshBox(loading, refresh, Modifier.padding(padding).fillMaxSize()) {
            LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                if (bill == null) {
                    if (!loading) item { Empty(Icons.Bill, "This bill is not on your phone yet", "Connect to the internet once to open it.", "Try again", refresh) }
                    return@LazyColumn
                }
                if (pending.isNotEmpty()) item {
                    if (pending.any { it.problem != null }) Notice("Some measurements need your attention. Open the marked items.")
                    else Notice("${pending.size} waiting to send. Totals update after sending.", action = "Send now") { model.send() }
                }
                item {
                    Panel {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text("RA${bill.sequence}" + (if (bill.isFinal) " · Final bill" else "") + (if (bill.project.isBlank()) "" else " · ${bill.project}"), Modifier.weight(1f), color = Muted)
                            StatusBadge(bill.status)
                        }
                        Figure("Total including GST", bill.total, Modifier.padding(top = 8.dp), strong = true)
                        Row(Modifier.padding(top = 12.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                            Figure("This claim", bill.claim, Modifier.weight(1f)); Figure(bill.taxLabel, bill.tax, Modifier.weight(1f))
                        }
                        Figure("Billed to date, before GST", bill.cumulative, Modifier.padding(top = 12.dp))
                        if (bill.hasExcess) Text("${bill.excess} is above the purchase order limit and is not in this claim. It is awaiting a PO amendment.", Modifier.padding(top = 12.dp), color = Warning)
                    }
                }
                item {
                    OutlinedTextField(search, { search = it }, Modifier.fillMaxWidth(), label = { Text("Search ${bill.items.size} items") }, singleLine = true,
                        trailingIcon = if (search.isEmpty()) null else { { IconButton({ search = "" }) { Icon(Icons.Close, "Clear search") } } })
                }
                val term = search.trim().lowercase()
                val shown = bill.items.filter { term.isEmpty() || "${it.number} ${it.title} ${it.uom} ${it.description}".lowercase().contains(term) }
                items(shown, { it.id }) { item ->
                    val mine = pending.filter { it.itemId == item.id }
                    val count = shownLines(item, pending).size
                    Panel(Modifier.clip(MaterialTheme.shapes.large).clickable { openItem(item.id) }) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text("${item.number} · ${item.title}", maxLines = 2, overflow = TextOverflow.Ellipsis, style = MaterialTheme.typography.titleMedium)
                                Text("PO ${item.poQuantity} · ${item.rate}", color = Muted, style = MaterialTheme.typography.bodySmall)
                                Text(if (count == 0) "Not measured in this bill" else "$count ${if (count == 1) "line" else "lines"}" + if (mine.isEmpty()) " · claim ${item.claim}" else "",
                                    Modifier.padding(top = 4.dp), style = MaterialTheme.typography.bodyMedium.merge(Figures), color = if (count == 0) Muted else Ink)
                                FlowRow(Modifier.padding(top = 4.dp), Arrangement.spacedBy(6.dp), Arrangement.spacedBy(6.dp)) {
                                    if (mine.any { it.problem != null }) Badge("Needs attention", Warning, WarningTint) else if (mine.isNotEmpty()) Badge("Waiting to send", Warning, WarningTint)
                                    if (item.overLimit) Badge("Above PO limit", Warning, WarningTint)
                                }
                            }
                            Icon(Icons.Next, null, tint = Muted)
                        }
                    }
                }
                if (shown.isEmpty()) item { Empty(Icons.Bill, "No matching items", "Try the item number or part of its name.") }
                if (bill.history.isNotEmpty()) item {
                    Panel {
                        Text("History", style = MaterialTheme.typography.titleMedium)
                        bill.history.forEach { Text("${it.at}: ${it.status.replaceFirstChar(Char::uppercase)} by ${it.by}" + if (it.remark.isBlank()) "" else "\n${it.remark}", Modifier.padding(top = 8.dp), color = Muted, style = MaterialTheme.typography.bodyMedium) }
                    }
                }
            }
        }
    }
    if (submitting && bill != null) SubmitSheet(bill, { submitting = false }) { remark, done -> model.submit(bill, remark) { ok -> done(); if (ok) submitting = false } }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable private fun SubmitSheet(bill: Bill, close: () -> Unit, submit: (String, () -> Unit) -> Unit) {
    var remark by rememberSaveable { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    ModalBottomSheet({ if (!busy) close() }, sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)) {
        Column(Modifier.padding(horizontal = 20.dp).padding(bottom = 20.dp), verticalArrangement = Arrangement.spacedBy(16.dp)) {
            Text("Submit RA${bill.sequence}?", style = MaterialTheme.typography.headlineSmall)
            Figure("Total including GST", bill.total, strong = true)
            Text("After you submit, the measurements, claims and printed details of this bill can no longer be changed.")
            OutlinedTextField(remark, { if (it.length <= 2000) remark = it }, Modifier.fillMaxWidth(), label = { Text("Note for the reviewer (optional)") }, minLines = 2)
            BigButton(if (busy) "Submitting…" else "Submit RA${bill.sequence}", enabled = !busy) { busy = true; submit(remark.trim()) { busy = false } }
            QuietButton("Not yet", Modifier.fillMaxWidth(), enabled = !busy, onClick = close)
        }
    }
}
