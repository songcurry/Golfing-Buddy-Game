import { createApp } from "vue";
import {
    ElConfigProvider,
    ElDialog,
    ElPagination,
    ElSkeleton,
} from "element-plus";
import "element-plus/es/components/config-provider/style/css";
import "element-plus/es/components/dialog/style/css";
import "element-plus/es/components/pagination/style/css";
import "element-plus/es/components/skeleton/style/css";
import "element-plus/es/components/message/style/css";
import "element-plus/es/components/message-box/style/css";
import App from "./App.vue";
import "./style.css";

const app = createApp(App);
for (const component of [ElConfigProvider, ElDialog, ElPagination, ElSkeleton])
    app.component(component.name, component);
app.mount("#app");
