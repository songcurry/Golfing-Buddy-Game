<script setup>
import GameIcon from "./GameIcon.vue";
import { labels, money, formatTime, gameStatus } from "../utils";
defineProps({
    game: { type: Object, required: true },
    user: { type: Object, default: null },
});
defineEmits(["open"]);
</script>
<template>
    <article class="game-card">
        <div class="card-cover" :class="{ full: game.format === 'full' }">
            <span class="court-label"
                >{{ labels[game.format] }} · {{ game.city }}</span
            ><span
                class="card-status"
                :class="{ waiting: game.confirmed_count >= game.capacity }"
                >{{ gameStatus(game) }}</span
            >
        </div>
        <div class="card-body">
            <h3>{{ game.title }}</h3>
            <div class="card-line">
                <GameIcon name="clock" /><span
                    >{{ formatTime(game.starts_at) }} —
                    {{ formatTime(game.ends_at, true) }}</span
                >
            </div>
            <div class="card-line">
                <GameIcon name="pin" /><span>{{ game.court_name }}</span>
            </div>
            <div class="card-tags">
                <el-tag size="small" type="info">{{
                    labels[game.intensity]
                }}</el-tag
                ><el-tag
                    v-if="
                        game.my_signup && game.my_signup.status !== 'cancelled'
                    "
                    size="small"
                    type="success"
                    >{{ labels[game.my_signup.status] }}</el-tag
                ><el-tag
                    v-if="user?.id === game.organizer_id"
                    size="small"
                    type="warning"
                    >我组织的</el-tag
                >
            </div>
            <div class="card-progress">
                <div>
                    <span
                        ><b>{{ game.confirmed_count }}</b> /
                        {{ game.capacity }} 人</span
                    ><span>{{
                        game.waitlisted_count
                            ? `${game.waitlisted_count} 人候补`
                            : `还差 ${Math.max(0, game.capacity - game.confirmed_count)} 位球友`
                    }}</span>
                </div>
                <el-progress
                    :percentage="
                        Math.min(
                            100,
                            Math.round(
                                (game.confirmed_count / game.capacity) * 100,
                            ),
                        )
                    "
                    :show-text="false"
                    :stroke-width="4"
                    color="#9bab87"
                />
            </div>
            <div class="card-bottom">
                <span class="price"
                    >{{
                        game.estimated_fee_cents
                            ? `¥${money(game.estimated_fee_cents)}`
                            : "免费"
                    }}<small>{{
                        game.estimated_fee_cents ? "/ 人 · 预估" : "一起打球"
                    }}</small></span
                ><el-button size="small" @click="$emit('open', game.id)"
                    >查看球局<GameIcon name="arrow"
                /></el-button>
            </div>
        </div>
    </article>
</template>
