package com.elitespaceinteriors.rabills

import kotlinx.coroutines.runBlocking
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertThrows
import org.junit.Assert.assertTrue
import org.junit.Test

class SyncTest {
    private class Memory : Store {
        val rows = linkedMapOf<String, Pending>()
        val bills = mutableMapOf<Long, Bill>()
        override fun pending(billId: Long?) = rows.values.filter { billId == null || it.billId == billId }
        override fun find(uuid: String) = rows[uuid]
        override fun put(change: Pending) { rows[change.line.uuid] = change }
        override fun remove(uuid: String) { rows.remove(uuid) }
        override fun replaceIfUnchanged(uuid: String, edit: Int, change: Pending?): Boolean {
            if (rows[uuid]?.edit != edit) return false
            if (change == null) remove(uuid) else put(change)
            return true
        }
        override fun saveBill(bill: Bill) { bills[bill.id] = bill }
        override fun bill(id: Long) = bills[id]
    }

    /** Behaves like the real server's save and delete rules. */
    private class Server : Remote {
        val lines = linkedMapOf<String, Line>()
        var online = true
        var loseReply = false
        var duringSend: () -> Unit = {}
        var refuse: Refused? = null
        var calls = 0
        private fun check() { calls++; if (!online) throw Offline(); refuse?.let { throw it }; duringSend() }
        private fun reply(): Bill { if (loseReply) { loseReply = false; throw Offline() }; return bill(lines.values.toList()) }
        override suspend fun bill(id: Long): Bill { check(); return reply() }
        override suspend fun save(change: Pending): Bill {
            check()
            val mine = change.line; val now = lines[mine.uuid]
            if (now == null) { if (change.baseRevision != null) throw Refused(409, "Deleted"); lines[mine.uuid] = mine.copy(revision = 1) }
            else if (!now.sameValues(mine)) { if (change.baseRevision != now.revision) throw Refused(409, "Changed", now); lines[mine.uuid] = mine.copy(revision = now.revision!! + 1) }
            return reply()
        }
        override suspend fun delete(change: Pending, revision: Int): Bill {
            check()
            val now = lines[change.line.uuid]
            if (now != null && now.revision != revision) throw Refused(409, "Changed", now)
            lines.remove(change.line.uuid)
            return reply()
        }
    }

    private companion object {
        fun item(lines: List<Line>) = Item(7, "1.1", title = "Door", uom = "NOS", mode = "count", poQuantity = "", rate = "", measured = "", limit = "", previous = "", claim = "", amount = "", pending = "", lines = lines)
        fun bill(lines: List<Line>) = Bill(1, "RA-1", 1, status = "draft", client = "", project = "", poNumber = "", total = "", lockVersion = 1, subtotal = "", tax = "", taxLabel = "", claim = "", cumulative = "", excess = "", items = listOf(item(lines)))
    }

    private val store = Memory()
    private val server = Server()
    private val sync = Sync(store, server)
    private val line = Line("u1", location = "Lobby", count = "2")
    private fun send() = runBlocking { sync.send() }
    private fun shown() = shownLines(item(server.lines.values.toList()), store.pending())

    @Test fun entriesWaitOfflineAndAreSentOnceOnline() {
        server.online = false
        sync.save(1, 7, line)
        sync.save(1, 7, line.copy(count = "3")) // Edited before it was sent: still one change.
        assertThrows(Offline::class.java) { send() }
        assertEquals(listOf(SendState.Waiting), shown().map { it.state })
        server.online = true
        send()
        assertTrue(store.rows.isEmpty())
        assertEquals(listOf("3"), server.lines.values.map { it.count })
        assertEquals("3", store.bills[1]!!.items[0].lines[0].count)
    }

    @Test fun aLostReplyDoesNotDuplicateTheLine() {
        server.loseReply = true
        sync.save(1, 7, line)
        assertThrows(Offline::class.java) { send() }
        send()
        assertEquals(1, server.lines.size)
        assertTrue(store.rows.isEmpty())
    }

    @Test fun anEditMadeWhileSendingIsNotLost() {
        sync.save(1, 7, line)
        server.duringSend = { server.duringSend = {}; sync.save(1, 7, line.copy(count = "9")) }
        send()
        assertEquals("9", server.lines["u1"]!!.count)
        assertEquals(2, server.lines["u1"]!!.revision)
        assertTrue(store.rows.isEmpty())
    }

    @Test fun someoneElsesChangeAsksWhichToKeep() {
        server.lines["u1"] = line.copy(count = "5", revision = 4)
        sync.save(1, 7, line.copy(count = "8", revision = 3))
        send()
        val change = store.pending().single()
        assertEquals("5", change.theirs!!.count)
        assertEquals(SendState.Attention, shown().single().state)
        send() // Not sent again by itself.
        assertEquals("5", server.lines["u1"]!!.count)
        sync.keepMine(change); send()
        assertEquals("8", server.lines["u1"]!!.count)

        server.lines["u1"] = line.copy(count = "1", revision = 9)
        sync.save(1, 7, line.copy(count = "2", revision = 5)); send()
        sync.keepTheirs(store.pending().single())
        assertEquals("1", server.lines["u1"]!!.count)
        assertTrue(store.rows.isEmpty())
    }

    @Test fun keepingMineAfterTheirDeleteBringsTheLineBack() {
        sync.save(1, 7, line.copy(revision = 3)); send()
        val change = store.pending().single()
        assertNull(change.theirs)
        sync.keepMine(change); send()
        assertEquals("2", server.lines["u1"]!!.count)
    }

    @Test fun deletingWorksBeforeAndAfterSending() {
        server.loseReply = true
        sync.save(1, 7, line)
        assertThrows(Offline::class.java) { send() } // The server has it, but this phone does not know.
        sync.delete(1, 7, line)
        assertTrue(shown().isEmpty())
        send()
        assertTrue(server.lines.isEmpty() && store.rows.isEmpty())

        server.online = false
        sync.save(1, 7, line.copy(uuid = "u2")); sync.delete(1, 7, line.copy(uuid = "u2"))
        server.online = true
        send()
        assertTrue(server.lines.isEmpty() && store.rows.isEmpty())
    }

    @Test fun undoingADeleteRestoresTheLine() {
        server.lines["u1"] = line.copy(revision = 1)
        val saved = line.copy(revision = 1)
        sync.delete(1, 7, saved); sync.undoDelete(1, 7, saved, "new"); send()
        assertEquals(setOf("u1"), server.lines.keys)
        sync.delete(1, 7, saved); send(); sync.undoDelete(1, 7, saved, "new"); send()
        assertEquals("Lobby", server.lines["new"]!!.location)
    }

    @Test fun refusedEntriesStayOnThePhone() {
        server.refuse = Refused(422, "Only a draft RA bill can be edited.")
        sync.save(1, 7, line); send()
        val change = store.pending().single()
        assertEquals("Only a draft RA bill can be edited.", change.problem)
        val calls = server.calls; send(); assertEquals(calls, server.calls)
        server.refuse = null; sync.retry(change); send()
        assertTrue(store.rows.isEmpty())
    }
}
