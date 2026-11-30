<script setup>
import { onMounted, ref } from "vue";
import { ElMessage } from "element-plus";
import { api } from "../api";
const props = defineProps({
    gameId: { type: Number, required: true },
    organizer: Boolean,
    open: Boolean,
});
const lineup = ref(null),
    loading = ref(true),
    busy = ref(false),
    error = ref("");
async function load() {
    loading.value = true;
    try {
        const { data } = await api(`/games/${props.gameId}/lineup`);
        lineup.value = data;
    } catch (failure) {
        error.value = failure.message;
    } finally {
        loading.value = false;
    }
}
async function generate() {
    busy.value = true;
    try {
        const { data } = await api(
            `/games/${props.gameId}/balance-teams`,
            "POST",
            {},
        );
        lineup.value = data;
        error.value = "";
        ElMessage.success("分队建议已生成");
    } catch (failure) {
        ElMessage.error(failure.message);
    } finally {
        busy.value = false;
    }
}
onMounted(load);
</script>
<template>
    <section class="lineup-panel">
        <div class="members-heading">
            <h3>分队建议</h3>
            <el-button
                v-if="organizer && open"
                size="small"
                :loading="busy"
                @click="generate"
                >{{ lineup ? "重新分队" : "平衡分队" }}</el-button
            >
        </div>
        <p class="inline-note">
            对 2–20
            位已签到球友分为人数相等的两队，参考自评球技、位置与身高，供组织者现场调整。
        </p>
        <el-skeleton v-if="loading" :rows="2" animated /><el-alert
            v-else-if="error"
            :title="error"
            type="error"
            :closable="false"
        />
        <p v-else-if="!lineup" class="inline-note">
            确认到场人员后，由组织者生成分队。
        </p>
        <template v-else
            ><el-alert
                v-if="lineup.is_stale"
                title="名单或球员资料已变化，当前显示历史分队，请重新生成。"
                type="warning"
                :closable="false"
                class="form-alert"
            />
            <div class="team-grid">
                <div
                    v-for="(key, index) in ['team_a', 'team_b']"
                    :key="key"
                    class="team-card"
                    :class="{ orange: index === 0 }"
                >
                    <h4>
                        {{ index === 0 ? "A 队" : "B 队"
                        }}<small>{{ lineup.teams[key].length }} 人</small>
                    </h4>
                    <div
                        v-for="player in lineup.teams[key]"
                        :key="player.user_id"
                        class="team-player"
                    >
                        <b>{{
                            player.jersey_number
                                ? `#${player.jersey_number}`
                                : player.name.slice(0, 1)
                        }}</b
                        ><span
                            >{{ player.name
                            }}<small
                                >{{ player.position }} ·
                                {{ player.height_cm }} cm</small
                            ></span
                        ><em>{{ player.skill_level }}/5</em>
                    </div>
                </div>
            </div>
            <p class="inline-note">
                两队球技总分差 {{ lineup.teams.metrics.skill_difference }} ·
                身高总和差 {{ lineup.teams.metrics.height_difference_cm }} cm
            </p></template
        >
    </section>
</template>
