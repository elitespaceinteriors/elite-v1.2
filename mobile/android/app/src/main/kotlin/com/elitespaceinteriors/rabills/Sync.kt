package com.elitespaceinteriors.rabills

import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock

/** Unsent changes and the last bill received, kept on the phone for the signed-in account. */
interface Store {
    fun pending(billId: Long? = null): List<Pending>
    fun find(uuid: String): Pending?
    fun put(change: Pending)
    fun remove(uuid: String)
    /** Applies [change] only if the line has not been edited again since [edit]. Returns false if it has. */
    fun replaceIfUnchanged(uuid: String, edit: Int, change: Pending?): Boolean
    fun saveBill(bill: Bill)
    fun bill(id: Long): Bill?
}

/** Queues measurement changes and sends them one at a time, oldest first. */
class Sync(private val store: Store, private val remote: Remote) {
    private val sending = Mutex()

    fun save(billId: Long, itemId: Long, line: Line) = queue(billId, itemId, line, delete = false)
    fun delete(billId: Long, itemId: Long, line: Line) = queue(billId, itemId, line, delete = true)

    private fun queue(billId: Long, itemId: Long, line: Line, delete: Boolean) {
        val before = store.find(line.uuid)
        store.put(Pending(line, billId, itemId, delete, if (before != null) before.baseRevision else line.revision, (before?.edit ?: 0) + 1))
    }

    /** Undo a delete that has not been sent, or bring the line back as a new one if it has. */
    fun undoDelete(billId: Long, itemId: Long, line: Line, newUuid: String) {
        val before = store.find(line.uuid)
        if (before?.delete == true) store.put(before.copy(line = line, delete = false, edit = before.edit + 1))
        else save(billId, itemId, line.copy(uuid = newUuid, revision = null))
    }

    /** Conflict: keep this phone's version, now based on what the server has. */
    fun keepMine(change: Pending) = store.put(change.copy(baseRevision = change.theirs?.revision, problem = null, theirs = null, conflict = false, edit = change.edit + 1,
        // The server's copy was deleted, so ours returns as a new line.
        line = change.line.copy(revision = change.theirs?.revision)))

    fun keepTheirs(change: Pending) = store.remove(change.line.uuid)

    fun retry(change: Pending) = store.put(change.copy(problem = null, edit = change.edit + 1))

    /** Sends everything waiting. Throws [Offline] or [SignedOut] and leaves the rest queued. */
    suspend fun send() = sending.withLock {
        val seen = mutableSetOf<Pair<String, Int>>()
        while (true) {
            val change = store.pending().firstOrNull { it.problem == null && (it.line.uuid to it.edit) !in seen } ?: break
            seen += change.line.uuid to change.edit
            try {
                sendOne(change)
            } catch (e: Refused) {
                val conflict = e.status == 409
                val problem = if (conflict && change.delete && e.current == null) null else e.message
                store.replaceIfUnchanged(change.line.uuid, change.edit, if (problem == null) null else change.copy(problem = problem, theirs = e.current, conflict = conflict))
            }
        }
    }

    private suspend fun sendOne(change: Pending) {
        val uuid = change.line.uuid
        val bill = if (!change.delete) remote.save(change) else {
            // A line deleted before its first send was confirmed may or may not have reached the server.
            val known = change.baseRevision ?: remote.bill(change.billId).also { store.saveBill(it) }.line(uuid)?.revision
            if (known == null) null else remote.delete(change, known)
        }
        if (bill != null) store.saveBill(bill)
        if (store.replaceIfUnchanged(uuid, change.edit, null)) return
        // Edited again while sending: the newer version is now based on what the server just stored.
        val newer = store.find(uuid) ?: return
        store.put(newer.copy(baseRevision = bill?.line(uuid)?.revision))
    }

    private fun Bill.line(uuid: String) = items.firstNotNullOfOrNull { item -> item.lines.firstOrNull { it.uuid == uuid } }
}
