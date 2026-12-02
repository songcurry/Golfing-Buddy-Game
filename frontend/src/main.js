import { createApp } from "vue";
import {
    ElAlert,
    ElAvatar,
    ElBadge,
    ElButton,
    ElCollapse,
    ElCollapseItem,
    ElConfigProvider,
    ElDatePicker,
    ElDialog,
    ElEmpty,
    ElForm,
    ElFormItem,
    ElInput,
    ElInputNumber,
    ElOption,
    ElPagination,
    ElProgress,
    ElSegmented,
    ElSelect,
    ElSkeleton,
    ElSkeletonItem,
    ElSwitch,
    ElTag,
} from "element-plus";
import "element-plus/es/components/alert/style/css";
import "element-plus/es/components/avatar/style/css";
import "element-plus/es/components/badge/style/css";
import "element-plus/es/components/button/style/css";
import "element-plus/es/components/collapse/style/css";
import "element-plus/es/components/collapse-item/style/css";
import "element-plus/es/components/config-provider/style/css";
import "element-plus/es/components/date-picker/style/css";
import "element-plus/es/components/dialog/style/css";
import "element-plus/es/components/empty/style/css";
import "element-plus/es/components/form/style/css";
import "element-plus/es/components/form-item/style/css";
import "element-plus/es/components/input/style/css";
import "element-plus/es/components/input-number/style/css";
import "element-plus/es/components/option/style/css";
import "element-plus/es/components/pagination/style/css";
import "element-plus/es/components/progress/style/css";
import "element-plus/es/components/segmented/style/css";
import "element-plus/es/components/select/style/css";
import "element-plus/es/components/skeleton/style/css";
import "element-plus/es/components/skeleton-item/style/css";
import "element-plus/es/components/switch/style/css";
import "element-plus/es/components/tag/style/css";
import "element-plus/es/components/message/style/css";
import "element-plus/es/components/message-box/style/css";
import App from "./App.vue";
import "./style.css";

const app = createApp(App);
for (const component of [
    ElAlert,
    ElAvatar,
    ElBadge,
    ElButton,
    ElCollapse,
    ElCollapseItem,
    ElConfigProvider,
    ElDatePicker,
    ElDialog,
    ElEmpty,
    ElForm,
    ElFormItem,
    ElInput,
    ElInputNumber,
    ElOption,
    ElPagination,
    ElProgress,
    ElSegmented,
    ElSelect,
    ElSkeleton,
    ElSkeletonItem,
    ElSwitch,
    ElTag,
])
    app.component(component.name, component);
app.mount("#app");
